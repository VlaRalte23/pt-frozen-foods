@extends('layouts.app')

@section('title', 'Settings')

@section('content')
<section class="page-heading"><div><h1>Settings</h1><p class="subheading">Choose how receipts and WhatsApp messages work.</p></div></section>
@if (session('success')) <div class="notice notice-success" role="status">{{ session('success') }}</div> @endif
@if ($errors->any()) <div class="notice" role="alert">{{ $errors->first() }}</div> @endif
<form class="settings-form" method="POST" action="{{ route('settings.update') }}">
    @csrf
    @method('PUT')
    <section class="panel settings-section">
        <h2>Receipt</h2>
        <div class="settings-fields">
            <label>Shop name on receipt<input name="receipt_heading" type="text" maxlength="120" required value="{{ old('receipt_heading', $settings['receipt_heading']) }}"></label>
            <label>Message at the bottom<input name="receipt_footer" type="text" maxlength="200" required value="{{ old('receipt_footer', $settings['receipt_footer']) }}"></label>
            <label>Paper width (mm)<input name="receipt_paper_width" type="number" min="40" max="210" step="1" required value="{{ old('receipt_paper_width', $settings['receipt_paper_width']) }}"><small>Usually 58 or 80 mm. Set the same size in Windows printer preferences.</small></label>
            <label>Receipt text size (pt)<input name="receipt_font_size" type="number" min="6" max="18" step="1" required value="{{ old('receipt_font_size', $settings['receipt_font_size']) }}"><small>Printer-friendly points; larger values increase text size across the receipt (6–18 pt).</small></label>
        </div>
        <label class="settings-option"><input type="hidden" name="auto_print" value="0"><input type="checkbox" name="auto_print" value="1" @checked(old('auto_print', $settings['auto_print']) == '1')><span><strong>Print after each sale</strong><small>Opens printing when a sale is completed.</small></span></label>
    </section>
    <section class="panel settings-section">
        <h2>WhatsApp</h2>
        <label class="settings-option"><input type="hidden" name="whatsapp_receipts" value="0"><input type="checkbox" name="whatsapp_receipts" value="1" @checked(old('whatsapp_receipts', $settings['whatsapp_receipts']) == '1')><span><strong>Send receipts</strong><small>Send a receipt after checkout to customers who agreed.</small></span></label>
        <label class="settings-option"><input type="hidden" name="whatsapp_reminders" value="0"><input type="checkbox" name="whatsapp_reminders" value="1" @checked(old('whatsapp_reminders', $settings['whatsapp_reminders']) == '1')><span><strong>Allow balance reminders</strong><small>Let staff send reminders to customers who agreed.</small></span></label>
        <p class="settings-note">WhatsApp also requires configured credentials and approved templates.</p>
    </section>
    <button class="button button-primary" type="submit">Save settings</button>
</form>
@endsection
