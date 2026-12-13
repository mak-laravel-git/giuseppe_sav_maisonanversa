<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_contents', function (Blueprint $table) {
            $table->string('story_panel_image_path')->nullable()->after('story_visible');
            $table->string('antwerp_image_path')->nullable()->after('antwerp_visible');
        });
    }

    public function down(): void
    {
        Schema::table('home_contents', function (Blueprint $table) {
            $table->dropColumn(['story_panel_image_path', 'antwerp_image_path']);
        });
    }
};
