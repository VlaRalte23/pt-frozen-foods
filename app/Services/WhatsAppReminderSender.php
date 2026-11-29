<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppReminderSender
{
    /** @return array{status: string, message: string} */
    public function send(Customer $customer, int $balance): array
    {
        if (app(AppSettings::class)->all()['whatsapp_reminders'] !== '1') {
            return ['status' => 'skipped', 'message' => 'WhatsApp reminders are disabled in settings.'];
        }
        if ($balance <= 0) {
            return ['status' => 'skipped', 'message' => 'This customer has no outstanding balance.'];
        }

        if (! $customer->phone || ! $customer->whatsapp_reminder_opt_in) {
            return ['status' => 'skipped', 'message' => 'A phone number and customer consent are required for WhatsApp reminders.'];
        }

        $token = config('services.whatsapp.token');
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $template = config('services.whatsapp.reminder_template');
        if (! $token || ! $phoneNumberId || ! $template) {
            return ['status' => 'not_configured', 'message' => 'WhatsApp credentials and an approved reminder template are required.'];
        }

        $recipient = app(WhatsAppReceiptSender::class)->formatPhone($customer->phone);
        if (! $recipient) {
            return ['status' => 'failed', 'message' => 'The saved customer number is not a valid international phone number.'];
        }

        try {
            $version = config('services.whatsapp.graph_api_version');
            $response = Http::withToken($token)->acceptJson()->asJson()->timeout(5)
                ->post("https://graph.facebook.com/{$version}/{$phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $recipient,
                    'type' => 'template',
                    'template' => [
                        'name' => $template,
                        'language' => ['code' => config('services.whatsapp.template_language')],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => [
                                ['type' => 'text', 'text' => $customer->name],
                                ['type' => 'text', 'text' => '₹'.number_format($balance, 0, '.', ',')],
                            ],
                        ]],
                    ],
                ]);

            if ($response->successful()) {
                return ['status' => 'sent', 'message' => 'WhatsApp accepted the balance reminder for delivery.'];
            }

            Log::warning('WhatsApp reminder request was rejected.', ['customer_id' => $customer->id, 'http_status' => $response->status(), 'error_code' => $response->json('error.code')]);
        } catch (\Throwable $exception) {
            Log::warning('WhatsApp reminder request failed.', ['customer_id' => $customer->id, 'exception' => $exception::class]);
        }

        return ['status' => 'failed', 'message' => 'WhatsApp could not accept the balance reminder. Please try again.'];
    }
}
