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
        Schema::table('home_heroes', function (Blueprint $table) {
            $table->string('media_type')->default('image')->after('image_path');
            $table->string('video_desktop_mp4_path')->nullable()->after('media_type');
            $table->string('video_desktop_webm_path')->nullable()->after('video_desktop_mp4_path');
            $table->string('poster_desktop_path')->nullable()->after('video_desktop_webm_path');
            $table->string('video_mobile_mp4_path')->nullable()->after('poster_desktop_path');
            $table->string('video_mobile_webm_path')->nullable()->after('video_mobile_mp4_path');
            $table->string('poster_mobile_path')->nullable()->after('video_mobile_webm_path');
        });
    }

    /**
     * Reverse the migrations. Uploaded video files stay on the public disk.
     */
    public function down(): void
    {
        Schema::table('home_heroes', function (Blueprint $table) {
            $table->dropColumn([
                'media_type',
                'video_desktop_mp4_path',
                'video_desktop_webm_path',
                'poster_desktop_path',
                'video_mobile_mp4_path',
                'video_mobile_webm_path',
                'poster_mobile_path',
            ]);
        });
    }
};
