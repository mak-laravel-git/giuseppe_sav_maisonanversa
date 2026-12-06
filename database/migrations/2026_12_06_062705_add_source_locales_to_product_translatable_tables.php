<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables whose rows remember, per column, the language the text was written in.
     *
     * @var list<string>
     */
    private const TABLES = [
        'products',
        'product_sections',
        'product_section_items',
        'product_faqs',
    ];

    /**
     * Run the migrations.
     *
     * A null value (every existing row) means every column is written in the
     * default locale, so current data keeps behaving exactly as before.
     */
    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->json('source_locales')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('source_locales');
            });
        }
    }
};
