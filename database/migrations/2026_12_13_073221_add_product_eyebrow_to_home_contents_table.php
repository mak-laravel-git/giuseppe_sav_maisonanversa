<?php

use App\Models\HomeContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_contents', function (Blueprint $table) {
            if (! Schema::hasColumn('home_contents', 'product_eyebrow')) {
                $table->text('product_eyebrow')->nullable();
            }
        });

        $page = HomeContent::query()->first();

        if ($page === null) {
            return;
        }

        $defaults = HomeContent::defaults();
        $fill = [];

        if (blank($page->getAttribute('product_eyebrow'))) {
            $fill['product_eyebrow'] = $defaults['product_eyebrow'] ?? '';
        }

        // Keep the storefront intro aligned with the managed home-content copy.
        if (blank($page->getAttribute('product_fallback_intro'))
            || $page->getAttribute('product_fallback_intro') === 'De Founding Edition. Beperkt tot 100 stuks in Europa. Elk stuk met een Heritage Certificate, een Passport en een persoonlijke brief.'
        ) {
            $fill['product_fallback_intro'] = $defaults['product_fallback_intro'] ?? '';
        }

        if ($fill !== []) {
            $page->updateWithoutTranslating($fill);
            $page->refresh();
        }

        foreach (['en', 'fr'] as $locale) {
            foreach (['product_eyebrow', 'product_fallback_intro'] as $column) {
                $value = HomeContent::localeDefaults($locale)[$column] ?? null;

                if ($value === null) {
                    continue;
                }

                $page->translations()->updateOrCreate(
                    [
                        'locale' => $locale,
                        'column' => $column,
                    ],
                    [
                        'value' => $value,
                        'source_hash' => $page->translationSourceHash($column),
                        'is_manual' => true,
                    ],
                );
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('home_contents', 'product_eyebrow')) {
            return;
        }

        Schema::table('home_contents', function (Blueprint $table) {
            $table->dropColumn('product_eyebrow');
        });
    }
};
