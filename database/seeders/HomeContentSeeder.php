<?php

namespace Database\Seeders;

use App\Models\HomeContent;
use Illuminate\Database\Seeder;

class HomeContentSeeder extends Seeder
{
    /**
     * Seed the singleton homepage content with Dutch source and manual EN/FR rows.
     */
    public function run(): void
    {
        $page = HomeContent::query()->first();

        if ($page === null) {
            $page = HomeContent::query()->create(HomeContent::defaults());
        }

        $this->seedManualTranslations($page);
    }

    private function seedManualTranslations(HomeContent $page): void
    {
        $page->loadMissing('translations');

        foreach (['en', 'fr'] as $locale) {
            foreach (HomeContent::localeDefaults($locale) as $column => $value) {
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
}
