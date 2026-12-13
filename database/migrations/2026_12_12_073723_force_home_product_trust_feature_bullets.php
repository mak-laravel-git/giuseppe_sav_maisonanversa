<?php

use App\Enums\ProductSectionKey;
use App\Models\Product;
use App\Models\ProductSection;
use App\Models\ProductSectionItem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Homepage Heritage block reads Trust badge titles. Replace the founding
 * product's trust strip with the approved feature bullets (NL source + EN/FR).
 */
return new class extends Migration
{
    public function up(): void
    {
        $product = Product::query()->where('slug', Product::FOUNDING_SLUG)->first();

        if ($product === null) {
            return;
        }

        $section = ProductSection::query()
            ->where('product_id', $product->id)
            ->where('key', ProductSectionKey::Trust->value)
            ->first();

        if ($section === null) {
            $section = ProductSection::query()->create([
                'product_id' => $product->id,
                'key' => ProductSectionKey::Trust->value,
                'is_visible' => true,
                'sort_order' => ProductSectionKey::Trust->defaultSortOrder(),
            ]);
        }

        $section->items()->each(function (ProductSectionItem $item): void {
            DB::table('translations')
                ->where('translatable_type', ProductSectionItem::class)
                ->where('translatable_id', $item->id)
                ->delete();

            $item->delete();
        });

        foreach ($this->bullets() as $sort => $bullet) {
            $item = $section->items()->create([
                'icon' => '◇',
                'title' => $bullet['nl'],
                'sort_order' => $sort,
                'source_locales' => ['title' => 'nl'],
            ]);

            $this->upsertTranslations($item, [
                'title' => [
                    'en' => $bullet['en'],
                    'fr' => $bullet['fr'],
                ],
            ]);
        }
    }

    public function down(): void
    {
        //
    }

    /**
     * @return list<array{nl: string, en: string, fr: string}>
     */
    private function bullets(): array
    {
        return [
            [
                'nl' => 'Carbon frame',
                'en' => 'Carbon frame',
                'fr' => 'Cadre carbone',
            ],
            [
                'nl' => 'Slagvlak in titanium',
                'en' => 'Titanium face',
                'fr' => 'Face de frappe en titane',
            ],
            [
                'nl' => 'Echt lederen greep',
                'en' => 'Genuine leather grip',
                'fr' => 'Poignée en cuir véritable',
            ],
            [
                'nl' => 'Heritage Certificate + Passport',
                'en' => 'Heritage Certificate + Passport',
                'fr' => 'Heritage Certificate + Passport',
            ],
            [
                'nl' => 'Founding Circle uitnodiging',
                'en' => 'Founding Circle invitation',
                'fr' => 'Invitation Founding Circle',
            ],
            [
                'nl' => 'Premium verpakking',
                'en' => 'Premium packaging',
                'fr' => 'Emballage premium',
            ],
        ];
    }

    /**
     * @param  array<string, array{en: string, fr: string}>  $columns
     */
    private function upsertTranslations(ProductSectionItem $model, array $columns): void
    {
        foreach ($columns as $column => $locales) {
            $source = (string) $model->{$column};
            $hash = hash('sha256', $source);

            foreach ($locales as $locale => $value) {
                DB::table('translations')->updateOrInsert(
                    [
                        'translatable_type' => ProductSectionItem::class,
                        'translatable_id' => $model->id,
                        'locale' => $locale,
                        'column' => $column,
                    ],
                    [
                        'value' => $value,
                        'source_hash' => $hash,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );
            }
        }
    }
};
