<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_change_settings_used_by_checkout(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner']))
            ->put(route('settings.update'), ['receipt_heading' => 'My Shop', 'receipt_footer' => 'Thank you', 'receipt_paper_width' => '58', 'receipt_font_size' => '14', 'auto_print' => '0', 'whatsapp_receipts' => '0', 'whatsapp_reminders' => '0'])
            ->assertRedirect(route('settings.edit'));

        $this->assertDatabaseHas('app_settings', ['key' => 'receipt_font_size', 'value' => '14']);

        $this->get(route('settings.edit'))->assertOk()->assertSee('Receipt text size (pt)')->assertSee('name="receipt_font_size"', false);
        $this->get(route('pos.index'))->assertOk()->assertSee('My Shop')->assertSee('Thank you')->assertSee('data-auto-print="0"', false)->assertSee('width: 48mm', false)->assertSee('font-size: 14pt', false);
    }

    #[DataProvider('managerRoles')]
    public function test_manager_accounts_can_view_and_update_settings(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get(route('settings.edit'))
            ->assertOk()
            ->assertSee('href="'.route('settings.edit').'"', false);

        $this->put(route('settings.update'), [
            'receipt_heading' => 'Manager Shop',
            'receipt_footer' => 'Thank you',
            'receipt_paper_width' => '58',
            'receipt_font_size' => '11',
            'auto_print' => '1',
            'whatsapp_receipts' => '1',
            'whatsapp_reminders' => '1',
        ])->assertRedirect(route('settings.edit'));

        $this->assertDatabaseHas('app_settings', ['key' => 'receipt_heading', 'value' => 'Manager Shop']);
    }

    public static function managerRoles(): array
    {
        return [
            'manager' => ['manager'],
            'sales manager' => ['sales_manager'],
        ];
    }

    #[DataProvider('invalidReceiptFontSizes')]
    public function test_owner_cannot_set_receipt_text_size_outside_supported_range(int $fontSize, string $message): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner']))
            ->from(route('settings.edit'))
            ->put(route('settings.update'), [
                'receipt_heading' => 'My Shop',
                'receipt_footer' => 'Thank you',
                'receipt_paper_width' => '58',
                'receipt_font_size' => (string) $fontSize,
                'auto_print' => '0',
                'whatsapp_receipts' => '0',
                'whatsapp_reminders' => '0',
            ])
            ->assertSessionHasErrors(['receipt_font_size' => $message]);

        $this->assertDatabaseMissing('app_settings', ['key' => 'receipt_font_size']);
    }

    public static function invalidReceiptFontSizes(): array
    {
        return [
            'below minimum' => [5, 'The receipt font size field must be at least 6.'],
            'above maximum' => [19, 'The receipt font size field must not be greater than 18.'],
        ];
    }

    public function test_unprivileged_account_cannot_view_or_change_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'cashier']));
        $this->get(route('settings.edit'))->assertForbidden();
        $this->put(route('settings.update'), [])->assertForbidden();
        $this->assertDatabaseCount('app_settings', 0);
    }
}
