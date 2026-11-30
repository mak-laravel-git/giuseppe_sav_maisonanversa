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
        Schema::table('clubs', function (Blueprint $table) {
            $table->string('email')->nullable()->after('phone');
            $table->string('instagram', 100)->nullable()->after('email');
            $table->unsignedSmallInteger('number_of_courts')->nullable()->after('instagram');
            $table->text('notes')->nullable()->after('number_of_courts');
            $table->string('outreach_status', 100)->nullable()->after('notes');
        });
    }

    /**
     * Reverse the migrations. The contact details entered in these columns are lost.
     */
    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->dropColumn(['email', 'instagram', 'number_of_courts', 'notes', 'outreach_status']);
        });
    }
};
