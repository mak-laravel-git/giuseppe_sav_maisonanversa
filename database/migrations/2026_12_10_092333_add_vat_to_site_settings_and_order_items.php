<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->decimal('vat_rate', 5, 2)->default(21);
        });

        // Orders placed before this change carry no VAT split: the rate in force
        // back then was not recorded, so none is invented for them.
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->decimal('vat_amount', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['vat_rate', 'vat_amount']);
        });

        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn('vat_rate');
        });
    }
};
