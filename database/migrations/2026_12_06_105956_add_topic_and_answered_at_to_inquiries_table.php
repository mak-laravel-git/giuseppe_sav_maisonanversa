<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->string('topic', 32)->nullable()->after('subject');
            $table->timestamp('answered_at')->nullable()->after('seen_at');

            $table->index('topic');
            $table->index('answered_at');
        });
    }

    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropIndex(['topic']);
            $table->dropIndex(['answered_at']);
            $table->dropColumn(['topic', 'answered_at']);
        });
    }
};
