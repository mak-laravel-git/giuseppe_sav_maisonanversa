<?php

use App\Models\HomeContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const NEW_LOCALIZED = [
        'product_title_line1',
        'product_title_line2',
        'product_title_line3',
        'product_fallback_intro',
        'product_cta_label',
        'product_cover_location',
        'product_status_available',
        'product_status_coming_soon',
        'product_status_sold_out',
        'product_pieces_line1',
        'product_pieces_line2',
        'product_numbered_line1',
        'product_numbered_line2',
        'product_feature_1',
        'product_feature_2',
        'product_feature_3',
        'product_feature_4',
        'product_feature_5',
        'product_feature_6',
        'product_fallback_name',
    ];

    /**
     * @var list<string>
     */
    private const NEW_SHARED = [
        'product_cover_brand',
    ];

    public function up(): void
    {
        Schema::table('home_contents', function (Blueprint $table) {
            if (! Schema::hasColumn('home_contents', 'product_visible')) {
                $table->boolean('product_visible')->default(true);
            }

            foreach ([...self::NEW_SHARED, ...self::NEW_LOCALIZED] as $column) {
                if (! Schema::hasColumn('home_contents', $column)) {
                    $table->text($column)->nullable();
                }
            }
        });

        $page = HomeContent::query()->first();

        if ($page === null) {
            return;
        }

        $defaults = HomeContent::defaults();
        $fill = ['product_visible' => true];

        foreach ([...self::NEW_SHARED, ...self::NEW_LOCALIZED] as $column) {
            $current = $page->getAttribute($column);

            if ($current === null || $current === '') {
                $fill[$column] = $defaults[$column] ?? '';
            }
        }

        $page->updateWithoutTranslating($fill);
        $page->refresh();

        foreach (['en', 'fr'] as $locale) {
            foreach (HomeContent::localeDefaults($locale) as $column => $value) {
                if (! in_array($column, self::NEW_LOCALIZED, true)) {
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
        Schema::table('home_contents', function (Blueprint $table) {
            $drop = [];

            foreach (['product_visible', ...self::NEW_SHARED, ...self::NEW_LOCALIZED] as $column) {
                if (Schema::hasColumn('home_contents', $column)) {
                    $drop[] = $column;
                }
            }

            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
