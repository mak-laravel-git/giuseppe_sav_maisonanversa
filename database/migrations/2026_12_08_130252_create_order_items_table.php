<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            // Not unique: a number returns to stock and is sold again, and old data
            // may still link a closed order to it. edition_pieces.order_id says who owns it.
            $table->foreignId('edition_piece_id')->nullable()->constrained('edition_pieces')->nullOnDelete();
            $table->unsignedSmallInteger('edition_number')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_amount', 10, 2);
            $table->unsignedInteger('released_quantity')->default(0);
            $table->timestamps();
        });

        Schema::table('return_items', function (Blueprint $table) {
            $table->foreignId('order_item_id')->nullable()->after('order_return_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('return_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_item_id');
        });

        Schema::dropIfExists('order_items');
    }
};
