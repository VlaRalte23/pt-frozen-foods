<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AppSettings
{
    public const DEFAULTS = [
        'receipt_heading' => 'PT FROZEN FOODS & REM BUSINESS',
        'receipt_footer' => 'KAN LAWM LUTUK E!',
        'receipt_paper_width' => '80',
        'receipt_font_size' => '11',
        'auto_print' => '1',
        'whatsapp_receipts' => '1',
        'whatsapp_reminders' => '1',
    ];

    public function all(): array
    {
        return array_replace(self::DEFAULTS, DB::table('app_settings')->pluck('value', 'key')->all());
    }
}
