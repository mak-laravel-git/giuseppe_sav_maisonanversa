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
        Schema::create('data_imports', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            // Holds the type while the import is open, so the unique index allows one per type.
            $table->string('active_key')->nullable()->unique();
            $table->string('status')->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('original_filename');
            $table->string('file_path')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('actionable_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('unchanged_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->string('failure_reason')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'id']);
        });

        Schema::create('data_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_number');
            $table->string('action');
            $table->string('result');
            // The record the row creates or changes; no foreign key, any type may be imported.
            $table->unsignedBigInteger('record_id')->nullable();
            $table->json('payload');
            $table->json('meta')->nullable();
            $table->json('errors')->nullable();
            $table->timestamps();

            $table->unique(['data_import_id', 'line_number']);
            $table->index(['data_import_id', 'result']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('data_import_rows');
        Schema::dropIfExists('data_imports');
    }
};
