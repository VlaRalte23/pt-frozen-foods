<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_change_settings_used_by_checkout(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner']))
            ->put(route('settings.update'), ['receipt_heading' => 'My Shop', 'receipt_footer' => 'Thank you', 'receipt_paper_width' => '58', 'auto_print' => '0', 'whatsapp_receipts' => '0', 'whatsapp_reminders' => '0'])
            ->assertRedirect(route('settings.edit'));

        $this->get(route('pos.index'))->assertOk()->assertSee('My Shop')->assertSee('Thank you')->assertSee('data-auto-print="0"', false)->assertSee('width: 48mm', false);
    }

    public function test_non_owner_cannot_view_or_change_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $this->get(route('settings.edit'))->assertForbidden();
        $this->put(route('settings.update'), [])->assertForbidden();
        $this->assertDatabaseCount('app_settings', 0);
    }
}
