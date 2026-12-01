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
        Schema::create('data_exports', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('format', 10);
            // Set while the export is being made, so one person cannot queue the same file twice.
            $table->string('active_key')->nullable()->unique();
            $table->string('status')->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Language of the page that asked, for the link in the notification.
            $table->string('locale', 5);
            $table->string('file_path')->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->index(['type', 'user_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('data_exports');
    }
};
