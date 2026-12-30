<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->string('return_name', 120)->nullable();
            $table->string('return_street', 160)->nullable();
            $table->string('return_house_number', 20)->nullable();
            $table->string('return_postal_code', 16)->nullable();
            $table->string('return_city', 120)->nullable();
            $table->char('return_country', 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['return_name', 'return_street', 'return_house_number', 'return_postal_code', 'return_city', 'return_country']);
        });
    }
};
