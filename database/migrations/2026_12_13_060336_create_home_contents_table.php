<?php

use App\Models\HomeContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_contents', function (Blueprint $table) {
            $table->id();

            foreach (HomeContent::VISIBLE_COLUMNS as $column) {
                $table->boolean($column)->default(true);
            }

            foreach ([...HomeContent::UNTRANSLATED_COLUMNS, ...HomeContent::LOCALIZED_COLUMNS] as $column) {
                $table->text($column);
            }

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_contents');
    }
};
