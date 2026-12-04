<?php

namespace App\Http\Controllers;

use App\Services\AppSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(AppSettings $settings): View
    {
        return view('settings.edit', ['settings' => $settings->all()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'receipt_heading' => ['required', 'string', 'max:120'],
            'receipt_footer' => ['required', 'string', 'max:200'],
            'receipt_paper_width' => ['required', 'integer', 'min:40', 'max:210'],
            'receipt_font_size' => ['required', 'integer', 'min:6', 'max:18'],
            'auto_print' => ['required', 'boolean'],
            'whatsapp_receipts' => ['required', 'boolean'],
            'whatsapp_reminders' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($validated): void {
            foreach ($validated as $key => $value) {
                DB::table('app_settings')->updateOrInsert(['key' => $key], ['value' => (string) $value]);
            }
        });

        return redirect()->route('settings.edit')->with('success', 'Settings saved.');
    }
}
