<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_page_contents', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 5)->unique();
            $table->string('greeting_morning')->nullable();
            $table->string('greeting_afternoon')->nullable();
            $table->string('greeting_evening')->nullable();
            $table->text('bubble_text')->nullable();
            $table->json('direct_rows')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_page_contents');
    }
};
