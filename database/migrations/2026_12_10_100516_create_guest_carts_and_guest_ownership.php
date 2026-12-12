<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A visitor without an account keeps a bag on their device. The browser holds a
     * random secret in a cookie; only its hash is stored here, so a copy of this
     * table cannot be used to open anybody's bag.
     */
    public function up(): void
    {
        Schema::create('guest_carts', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        // A line belongs to a member or to a guest bag, never both and never none
        // (the CartItem model enforces it).
        Schema::table('cart_items', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->foreignId('guest_cart_id')->nullable()->after('user_id')
                ->constrained('guest_carts')->cascadeOnDelete();
            $table->unique(['guest_cart_id', 'product_id', 'line_key']);
        });

        Schema::table('cart_gifts', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->foreignId('guest_cart_id')->nullable()->unique()->after('user_id')
                ->constrained('guest_carts')->cascadeOnDelete();
        });

        Schema::table('edition_pieces', function (Blueprint $table) {
            $table->foreignId('reserved_by_guest_cart_id')->nullable()->after('reserved_by_user_id')
                ->constrained('guest_carts')->nullOnDelete();
        });

        // The bag an order was paid from, so a guest's bag is emptied after paying
        // and two guests are never mistaken for each other.
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('guest_cart_id')->nullable()->after('user_id')
                ->constrained('guest_carts')->nullOnDelete();
        });

        // One single-use link per guest order, to open an account with the email
        // the order was paid with.
        Schema::create('guest_order_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_order_claims');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guest_cart_id');
        });

        Schema::table('edition_pieces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reserved_by_guest_cart_id');
        });

        DB::table('cart_gifts')->whereNull('user_id')->delete();

        Schema::table('cart_gifts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guest_cart_id');
            $table->foreignId('user_id')->nullable(false)->change();
        });

        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropUnique(['guest_cart_id', 'product_id', 'line_key']);
        });

        DB::table('cart_items')->whereNull('user_id')->delete();

        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guest_cart_id');
            $table->foreignId('user_id')->nullable(false)->change();
        });

        Schema::dropIfExists('guest_carts');
    }
};
