<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('story_pages', function (Blueprint $table) {
            $table->string('hero_media_type')->default('image')->after('hero_image_path');
            $table->string('hero_video_desktop_mp4_path')->nullable()->after('hero_media_type');
            $table->string('hero_video_desktop_webm_path')->nullable()->after('hero_video_desktop_mp4_path');
            $table->string('hero_poster_desktop_path')->nullable()->after('hero_video_desktop_webm_path');
            $table->string('hero_video_mobile_mp4_path')->nullable()->after('hero_poster_desktop_path');
            $table->string('hero_video_mobile_webm_path')->nullable()->after('hero_video_mobile_mp4_path');
            $table->string('hero_poster_mobile_path')->nullable()->after('hero_video_mobile_webm_path');
        });
    }

    /**
     * Reverse the migrations. Uploaded video files stay on the public disk.
     */
    public function down(): void
    {
        Schema::table('story_pages', function (Blueprint $table) {
            $table->dropColumn([
                'hero_media_type',
                'hero_video_desktop_mp4_path',
                'hero_video_desktop_webm_path',
                'hero_poster_desktop_path',
                'hero_video_mobile_mp4_path',
                'hero_video_mobile_webm_path',
                'hero_poster_mobile_path',
            ]);
        });
    }
};
