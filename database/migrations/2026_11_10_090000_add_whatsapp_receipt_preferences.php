<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->boolean('whatsapp_opt_in')->default(false)->after('phone');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->string('whatsapp_status', 30)->nullable()->after('change_due');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn('whatsapp_status');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('whatsapp_opt_in');
        });
    }
};
