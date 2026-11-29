<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Sale;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppReceiptSender
{
    /**
     * @param  array<int, array{name: string, quantity: int, quantity_unit: string, mrp: int, unit_price: int, line_total: int}>  $items
     * @return array{status: string, message: string}
     */
    public function send(Sale $sale, ?Customer $customer, array $items): array
    {
        if (! $customer || ! $customer->phone) {
            return [
                'status' => 'skipped',
                'message' => 'WhatsApp receipt skipped: this sale has no regular customer phone number.',
            ];
        }

        if (! $customer->whatsapp_opt_in) {
            return [
                'status' => 'skipped',
                'message' => 'WhatsApp receipt skipped: this customer has not agreed to WhatsApp messages.',
            ];
        }

        $token = config('services.whatsapp.token');
        $phoneNumberId = config('services.whatsapp.phone_number_id');
        $template = config('services.whatsapp.receipt_template');

        if (! $token || ! $phoneNumberId || ! $template) {
            return [
                'status' => 'not_configured',
                'message' => 'Sale complete. WhatsApp sending needs Business API credentials and an approved receipt template.',
            ];
        }

        $recipient = $this->formatPhone($customer->phone);

        if (! $recipient) {
            return [
                'status' => 'failed',
                'message' => 'Sale complete, but the saved customer number is not a valid international phone number.',
            ];
        }

        $version = config('services.whatsapp.graph_api_version');
        $endpoint = "https://graph.facebook.com/{$version}/{$phoneNumberId}";

        try {
            $pdf = Pdf::loadView('receipts.whatsapp', [
                'sale' => $sale,
                'customer' => $customer,
                'items' => $items,
                'settings' => app(AppSettings::class)->all(),
            ])->setPaper('a4');

            $mediaResponse = Http::withToken($token)
                ->timeout(8)
                ->attach('file', $pdf->output(), 'receipt-'.$sale->receipt_number.'.pdf', ['application/pdf'])
                ->post("{$endpoint}/media", [
                    'messaging_product' => 'whatsapp',
                ]);

            if (! $mediaResponse->successful() || ! $mediaResponse->json('id')) {
                Log::warning('WhatsApp receipt PDF upload was rejected.', [
                    'sale_id' => $sale->id,
                    'http_status' => $mediaResponse->status(),
                    'error_code' => $mediaResponse->json('error.code'),
                ]);

                return [
                    'status' => 'failed',
                    'message' => 'Sale complete, but WhatsApp could not upload the receipt. The sale was not affected.',
                ];
            }

            $response = Http::withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout(5)
                ->post("{$endpoint}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $recipient,
                    'type' => 'template',
                    'template' => [
                        'name' => $template,
                        'language' => ['code' => config('services.whatsapp.template_language')],
                        'components' => [
                            [
                                'type' => 'header',
                                'parameters' => [[
                                    'type' => 'document',
                                    'document' => [
                                        'id' => $mediaResponse->json('id'),
                                        'filename' => 'Receipt-'.$sale->receipt_number.'.pdf',
                                    ],
                                ]],
                            ],
                            [
                                'type' => 'body',
                                'parameters' => [
                                    ['type' => 'text', 'text' => $sale->receipt_number],
                                    ['type' => 'text', 'text' => '₹'.number_format($sale->total, 0, '.', ',')],
                                ],
                            ],
                        ],
                    ],
                ]);

            if ($response->successful()) {
                return [
                    'status' => 'sent',
                    'message' => 'WhatsApp accepted the receipt message for delivery.',
                ];
            }

            Log::warning('WhatsApp receipt request was rejected.', [
                'sale_id' => $sale->id,
                'http_status' => $response->status(),
                'error_code' => $response->json('error.code'),
            ]);
        } catch (ConnectionException $exception) {
            Log::warning('WhatsApp receipt request could not connect.', [
                'sale_id' => $sale->id,
                'exception' => $exception::class,
            ]);
        } catch (\Throwable $exception) {
            Log::error('WhatsApp receipt generation or send failed unexpectedly.', [
                'sale_id' => $sale->id,
                'exception' => $exception::class,
            ]);
        }

        return [
            'status' => 'failed',
            'message' => 'Sale complete, but WhatsApp could not accept the receipt. The sale was not affected.',
        ];
    }

    public function formatPhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $countryCode = preg_replace('/\D+/', '', (string) config('services.whatsapp.default_country_code')) ?? '';

        if (strlen($digits) === 10 && $countryCode !== '') {
            $digits = $countryCode.$digits;
        } elseif (str_starts_with($digits, '0')) {
            $digits = ltrim($digits, '0');

            if (strlen($digits) === 10 && $countryCode !== '') {
                $digits = $countryCode.$digits;
            }
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
    }
}
