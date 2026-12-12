<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bag_contents', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 5)->unique();
            $table->string('title')->nullable();
            $table->string('empty_message')->nullable();
            $table->string('empty_link_label')->nullable();
            $table->string('gift_label')->nullable();
            $table->string('gift_helper')->nullable();
            $table->string('gift_placeholder')->nullable();
            $table->string('ritual_heading')->nullable();
            $table->string('shipping_line')->nullable();
            $table->string('payment_line')->nullable();
            $table->string('continue_label')->nullable();
            $table->string('checkout_label')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bag_contents');
    }
};
