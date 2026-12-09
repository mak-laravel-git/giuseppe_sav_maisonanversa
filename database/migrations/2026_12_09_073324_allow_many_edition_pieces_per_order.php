<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An order can now hold a number from each limited edition it contains, so
     * order_id no longer points at one piece alone. A number still has only one
     * owner: the unique (product_id, edition_number) is untouched.
     */
    public function up(): void
    {
        Schema::table('edition_pieces', function (Blueprint $table) {
            $table->dropUnique(['order_id']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::table('edition_pieces', function (Blueprint $table) {
            $table->dropIndex(['order_id']);
            $table->unique('order_id');
        });
    }
};
