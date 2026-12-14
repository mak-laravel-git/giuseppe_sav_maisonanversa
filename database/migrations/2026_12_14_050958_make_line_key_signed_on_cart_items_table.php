<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A bag line for a product with options keeps minus the option's id in
     * `line_key`, which an unsigned column refuses.
     */
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->bigInteger('line_key')->default(0)->change();
        });
    }

    /**
     * Bag lines with an option cannot be kept in an unsigned column, so they are
     * removed.
     */
    public function down(): void
    {
        DB::table('cart_items')->where('line_key', '<', 0)->delete();

        Schema::table('cart_items', function (Blueprint $table) {
            $table->unsignedBigInteger('line_key')->default(0)->change();
        });
    }
};
