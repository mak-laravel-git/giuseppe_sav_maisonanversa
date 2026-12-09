<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The edition number a member picked when putting a limited edition in the
     * cart. It is only a wish: the number is held when they go to payment.
     */
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->foreignId('edition_piece_id')->nullable()->after('quantity')
                ->constrained('edition_pieces')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('edition_piece_id');
        });
    }
};
