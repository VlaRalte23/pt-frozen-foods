<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->unsignedBigInteger('credit_balance')->default(0);
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_credit_applied')->default(0);
            $table->unsignedBigInteger('customer_credit_added')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn(['customer_credit_applied', 'customer_credit_added']);
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('credit_balance');
        });
    }
};
