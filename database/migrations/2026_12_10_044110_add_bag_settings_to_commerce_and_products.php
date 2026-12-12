<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('cart_hold_minutes')->default(15)->after('purchases_enabled');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->json('ritual_product_ids')->nullable();
        });

        Schema::table('cart_items', function (Blueprint $table) {
            $table->decimal('seen_unit_amount', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropColumn('seen_unit_amount');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('ritual_product_ids');
        });

        Schema::table('commerce_settings', function (Blueprint $table) {
            $table->dropColumn('cart_hold_minutes');
        });
    }
};
