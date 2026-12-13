<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateHomeContentRequest;
use App\Models\HomeContent;
use App\Support\Imagery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class HomeContentController extends Controller
{
    public function edit(Request $request, string $locale): Response
    {
        $page = HomeContent::current()->load('translations');

        return Inertia::render('admin/home-content/edit', [
            'visibility' => $this->visibilityPayload($page),
            'shared' => $this->sharedPayload($page),
            'contents' => $this->contentsBundle($page),
            'images' => $this->imagesPayload($page),
            'fallbacks' => $this->fallbackImages(),
            'fieldLabels' => $this->fieldLabels(),
            'locales' => array_values(config('maison.locales')),
            'sections' => $this->sectionMeta(),
        ]);
    }

    public function update(UpdateHomeContentRequest $request, string $locale): RedirectResponse
    {
        $page = HomeContent::current();
        $validated = $request->validated();
        $contents = $validated['contents'];
        $shared = $validated['shared'];
        $sourceLocale = (string) config('maison.default_locale');

        $data = [];

        foreach (HomeContent::VISIBLE_COLUMNS as $column) {
            $data[$column] = (bool) $validated[$column];
        }

        foreach (HomeContent::UNTRANSLATED_COLUMNS as $column) {
            $data[$column] = (string) ($shared[$column] ?? '');
        }

        foreach (HomeContent::LOCALIZED_COLUMNS as $column) {
            $data[$column] = (string) ($contents[$sourceLocale][$column] ?? '');
        }

        $page->updateWithoutTranslating($data);
        $page->refresh();

        foreach ($this->translationLocales() as $targetLocale) {
            if ($targetLocale === $sourceLocale) {
                continue;
            }

            foreach (HomeContent::LOCALIZED_COLUMNS as $column) {
                $page->translations()->updateOrCreate(
                    [
                        'locale' => $targetLocale,
                        'column' => $column,
                    ],
                    [
                        'value' => (string) ($contents[$targetLocale][$column] ?? ''),
                        'source_hash' => $page->translationSourceHash($column),
                        'is_manual' => true,
                    ],
                );
            }
        }

        $this->applyImages($request, $page->fresh() ?? $page);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Home content saved.')]);

        return back();
    }

    /**
     * @return array<string, bool>
     */
    private function visibilityPayload(HomeContent $page): array
    {
        $payload = [];

        foreach (HomeContent::VISIBLE_COLUMNS as $column) {
            $payload[$column] = (bool) $page->getAttribute($column);
        }

        return $payload;
    }

    /**
     * @return array<string, string>
     */
    private function sharedPayload(HomeContent $page): array
    {
        $payload = [];

        foreach (HomeContent::UNTRANSLATED_COLUMNS as $column) {
            $payload[$column] = (string) ($page->getAttribute($column) ?? '');
        }

        return $payload;
    }

    /**
     * @return array<string, string|null>
     */
    private function imagesPayload(HomeContent $page): array
    {
        $payload = [];

        foreach (HomeContent::IMAGE_SLOTS as $slot => $column) {
            $payload["{$slot}_image_url"] = $this->imageUrl($page->getAttribute($column));
        }

        return $payload;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function contentsBundle(HomeContent $page): array
    {
        $bundle = [];
        $sourceLocale = (string) config('maison.default_locale');

        $page->loadMissing('translations');

        foreach ($this->translationLocales() as $targetLocale) {
            $bundle[$targetLocale] = [];

            foreach (HomeContent::LOCALIZED_COLUMNS as $column) {
                $source = (string) ($page->getAttribute($column) ?? '');

                if ($targetLocale === $sourceLocale) {
                    $bundle[$targetLocale][$column] = $source;

                    continue;
                }

                $row = $page->translations->first(
                    fn ($translation): bool => $translation->locale === $targetLocale
                        && $translation->column === $column,
                );

                if (filled($row?->value)) {
                    $bundle[$targetLocale][$column] = (string) $row->value;

                    continue;
                }

                $fallback = HomeContent::localeDefaults($targetLocale)[$column] ?? $source;
                $bundle[$targetLocale][$column] = $fallback;
            }
        }

        return $bundle;
    }

    /**
     * @return list<array{
     *     id: string,
     *     label: string,
     *     description: string,
     *     visible: string,
     *     groups: list<array{title: string, hint: string|null, localized: list<string>, shared: list<string>, image: string|null}>
     * }>
     */
    private function sectionMeta(): array
    {
        return [
            [
                'id' => 'marquee',
                'label' => 'Marquee ticker',
                'description' => 'Dark scrolling strip under the hero.',
                'visible' => 'marquee_visible',
                'groups' => [
                    [
                        'title' => 'Ticker lines',
                        'hint' => 'Brand names stay the same in every language.',
                        'localized' => ['marquee_item_1', 'marquee_item_6', 'marquee_item_7', 'marquee_item_8'],
                        'shared' => ['marquee_item_2', 'marquee_item_3', 'marquee_item_4', 'marquee_item_5'],
                        'image' => null,
                    ],
                ],
            ],
            [
                'id' => 'intro',
                'label' => 'Opening quote',
                'description' => 'Short centered quote after the marquee.',
                'visible' => 'intro_visible',
                'groups' => [
                    [
                        'title' => 'Quote',
                        'hint' => null,
                        'localized' => ['intro_eyebrow', 'intro_quote'],
                        'shared' => [],
                        'image' => null,
                    ],
                ],
            ],
            [
                'id' => 'story',
                'label' => 'Our story band',
                'description' => 'Three-column story block: copy, center panel, values.',
                'visible' => 'story_visible',
                'groups' => [
                    [
                        'title' => 'Left column copy',
                        'hint' => null,
                        'localized' => ['story_eyebrow', 'story_title', 'story_body', 'story_cta_label'],
                        'shared' => [],
                        'image' => null,
                    ],
                    [
                        'title' => 'Center panel photograph',
                        'hint' => 'Optional. Leave empty to keep the Maison logo design.',
                        'localized' => [],
                        'shared' => [],
                        'image' => 'story_panel',
                    ],
                    [
                        'title' => 'Center panel footer',
                        'hint' => 'Bottom bar under the photograph / logo.',
                        'localized' => ['story_panel_location'],
                        'shared' => ['story_panel_brand', 'story_panel_tagline'],
                        'image' => null,
                    ],
                    [
                        'title' => 'Values column',
                        'hint' => null,
                        'localized' => [
                            'story_value_1_title',
                            'story_value_1_desc',
                            'story_value_2_title',
                            'story_value_2_desc',
                            'story_value_3_title',
                            'story_value_3_desc',
                            'story_value_4_title',
                            'story_value_4_desc',
                        ],
                        'shared' => [],
                        'image' => null,
                    ],
                ],
            ],
            [
                'id' => 'antwerp',
                'label' => 'Rooted in Antwerp',
                'description' => 'City story with portrait photograph on the right.',
                'visible' => 'antwerp_visible',
                'groups' => [
                    [
                        'title' => 'Copy and figures',
                        'hint' => null,
                        'localized' => [
                            'antwerp_eyebrow',
                            'antwerp_title',
                            'antwerp_body',
                            'antwerp_stat_1_line2',
                            'antwerp_stat_2_line1',
                            'antwerp_stat_3_line1',
                        ],
                        'shared' => ['antwerp_stat_1_line1', 'antwerp_stat_2_line2'],
                        'image' => null,
                    ],
                    [
                        'title' => 'Cityscape photograph',
                        'hint' => 'Optional. Leave empty to keep the default Antwerp cityscape.',
                        'localized' => ['antwerp_image_alt', 'antwerp_image_caption'],
                        'shared' => [],
                        'image' => 'antwerp',
                    ],
                ],
            ],
            [
                'id' => 'product',
                'label' => 'Heritage product spotlight',
                'description' => 'Three-column Founding Edition band. Copy is only from this page (per locale). Cover image and piece count stay live from the founding product.',
                'visible' => 'product_visible',
                'groups' => [
                    [
                        'title' => 'Copy',
                        'hint' => 'What you write here is what the homepage shows for that language.',
                        'localized' => [
                            'product_eyebrow',
                            'product_title_line1',
                            'product_title_line2',
                            'product_title_line3',
                            'product_fallback_intro',
                            'product_cta_label',
                            'product_fallback_name',
                        ],
                        'shared' => [],
                        'image' => null,
                    ],
                    [
                        'title' => 'Feature list',
                        'hint' => null,
                        'localized' => [
                            'product_feature_1',
                            'product_feature_2',
                            'product_feature_3',
                            'product_feature_4',
                            'product_feature_5',
                            'product_feature_6',
                        ],
                        'shared' => [],
                        'image' => null,
                    ],
                    [
                        'title' => 'Cover overlay and edition box',
                        'hint' => 'Cover photograph and the big number stay dynamic from the founding product / inventory.',
                        'localized' => [
                            'product_cover_location',
                            'product_status_available',
                            'product_status_coming_soon',
                            'product_status_sold_out',
                            'product_pieces_line1',
                            'product_pieces_line2',
                            'product_numbered_line1',
                            'product_numbered_line2',
                        ],
                        'shared' => ['product_cover_brand'],
                        'image' => null,
                    ],
                ],
            ],
            [
                'id' => 'register',
                'label' => 'Founding Circle register',
                'description' => 'Register CTA and places-taken counter chrome.',
                'visible' => 'register_visible',
                'groups' => [
                    [
                        'title' => 'Register copy',
                        'hint' => 'Live numbers still come from inventory.',
                        'localized' => [
                            'register_eyebrow',
                            'register_title',
                            'register_body',
                            'register_cta_label',
                            'register_counter_label',
                        ],
                        'shared' => [],
                        'image' => null,
                    ],
                ],
            ],
            [
                'id' => 'unboxing',
                'label' => 'Heritage experience',
                'description' => 'Unboxing steps for Heritage Nº 001.',
                'visible' => 'unboxing_visible',
                'groups' => [
                    [
                        'title' => 'Header',
                        'hint' => null,
                        'localized' => [
                            'unboxing_eyebrow',
                            'unboxing_title_line1',
                            'unboxing_title_line2',
                            'unboxing_body',
                            'unboxing_cta_label',
                        ],
                        'shared' => [],
                        'image' => null,
                    ],
                    [
                        'title' => 'Steps',
                        'hint' => 'Some step titles stay English brand names.',
                        'localized' => [
                            'unboxing_step_1_title',
                            'unboxing_step_1_desc',
                            'unboxing_step_2_title',
                            'unboxing_step_2_desc',
                            'unboxing_step_3_desc',
                            'unboxing_step_4_desc',
                            'unboxing_step_5_desc',
                            'unboxing_step_6_desc',
                        ],
                        'shared' => [
                            'unboxing_step_3_title',
                            'unboxing_step_4_title',
                            'unboxing_step_5_title',
                            'unboxing_step_6_title',
                        ],
                        'image' => null,
                    ],
                ],
            ],
            [
                'id' => 'circle',
                'label' => 'Founding Circle benefits',
                'description' => 'Benefits grid and Circle CTA.',
                'visible' => 'circle_visible',
                'groups' => [
                    [
                        'title' => 'Intro',
                        'hint' => null,
                        'localized' => ['circle_eyebrow', 'circle_title_prefix', 'circle_body', 'circle_cta_label'],
                        'shared' => ['circle_title_brand'],
                        'image' => null,
                    ],
                    [
                        'title' => 'Benefits',
                        'hint' => null,
                        'localized' => [
                            'circle_benefit_1_title',
                            'circle_benefit_1_desc',
                            'circle_benefit_2_title',
                            'circle_benefit_2_desc',
                            'circle_benefit_3_title',
                            'circle_benefit_3_desc',
                            'circle_benefit_4_title',
                            'circle_benefit_4_desc',
                            'circle_benefit_5_title',
                            'circle_benefit_5_desc',
                            'circle_benefit_6_title',
                            'circle_benefit_6_desc',
                        ],
                        'shared' => [],
                        'image' => null,
                    ],
                ],
            ],
            [
                'id' => 'content_grid',
                'label' => 'Content doorways',
                'description' => 'Four editorial cards under the pre-order band.',
                'visible' => 'content_grid_visible',
                'groups' => [
                    [
                        'title' => 'Cards',
                        'hint' => 'Journal and Club Corner eyebrows stay English.',
                        'localized' => [
                            'content_card_1_eye',
                            'content_card_1_title',
                            'content_card_1_link',
                            'content_card_2_title',
                            'content_card_2_desc',
                            'content_card_2_link',
                            'content_card_3_title',
                            'content_card_3_desc',
                            'content_card_3_link',
                            'content_card_4_eye',
                            'content_card_4_title',
                            'content_card_4_desc',
                            'content_card_4_link',
                        ],
                        'shared' => ['content_card_2_eye', 'content_card_3_eye'],
                        'image' => null,
                    ],
                ],
            ],
            [
                'id' => 'manifesto',
                'label' => 'Manifesto line',
                'description' => 'Closing English line above the newsletter.',
                'visible' => 'manifesto_visible',
                'groups' => [
                    [
                        'title' => 'Line',
                        'hint' => 'Stays English in every locale.',
                        'localized' => [],
                        'shared' => ['manifesto_line'],
                        'image' => null,
                    ],
                ],
            ],
            [
                'id' => 'newsletter',
                'label' => 'Heritage Letter',
                'description' => 'Newsletter band copy. Form labels stay shared.',
                'visible' => 'newsletter_visible',
                'groups' => [
                    [
                        'title' => 'Band copy',
                        'hint' => null,
                        'localized' => [
                            'newsletter_eyebrow',
                            'newsletter_title_line1',
                            'newsletter_body',
                        ],
                        'shared' => ['newsletter_title_line2'],
                        'image' => null,
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function fieldLabels(): array
    {
        return [
            'marquee_item_1' => 'Ticker line 1',
            'marquee_item_2' => 'Brand name',
            'marquee_item_3' => 'Brand tagline',
            'marquee_item_4' => 'Product name',
            'marquee_item_5' => 'Edition name',
            'marquee_item_6' => 'City line',
            'marquee_item_7' => 'Pieces line',
            'marquee_item_8' => 'Numbered line',
            'intro_eyebrow' => 'Eyebrow',
            'intro_quote' => 'Quote',
            'story_eyebrow' => 'Eyebrow',
            'story_title' => 'Title',
            'story_body' => 'Body',
            'story_cta_label' => 'CTA label',
            'story_panel_brand' => 'Panel name',
            'story_panel_tagline' => 'Footer tagline',
            'story_panel_location' => 'Footer location line',
            'story_value_1_title' => 'Value 1 title',
            'story_value_1_desc' => 'Value 1 description',
            'story_value_2_title' => 'Value 2 title',
            'story_value_2_desc' => 'Value 2 description',
            'story_value_3_title' => 'Value 3 title',
            'story_value_3_desc' => 'Value 3 description',
            'story_value_4_title' => 'Value 4 title',
            'story_value_4_desc' => 'Value 4 description',
            'antwerp_eyebrow' => 'Eyebrow',
            'antwerp_title' => 'Title',
            'antwerp_body' => 'Body',
            'antwerp_stat_1_line1' => 'Figure 1 label (top)',
            'antwerp_stat_1_line2' => 'Figure 1 label (bottom)',
            'antwerp_stat_2_line1' => 'Figure 2 label (top)',
            'antwerp_stat_2_line2' => 'Figure 2 label (bottom)',
            'antwerp_stat_3_line1' => 'Figure 3 label',
            'antwerp_image_alt' => 'Image alt text',
            'antwerp_image_caption' => 'Image caption (bottom)',
            'product_eyebrow' => 'Eyebrow',
            'product_title_line1' => 'Headline line 1',
            'product_title_line2' => 'Headline line 2',
            'product_title_line3' => 'Headline line 3',
            'product_fallback_intro' => 'Intro',
            'product_cta_label' => 'CTA label',
            'product_cover_brand' => 'Cover brand name',
            'product_cover_location' => 'Cover location line',
            'product_status_available' => 'Status: available',
            'product_status_coming_soon' => 'Status: coming soon',
            'product_status_sold_out' => 'Status: sold out',
            'product_pieces_line1' => 'Edition box line 1',
            'product_pieces_line2' => 'Edition box line 2',
            'product_numbered_line1' => 'Numbered line 1',
            'product_numbered_line2' => 'Numbered line 2',
            'product_feature_1' => 'Feature 1',
            'product_feature_2' => 'Feature 2',
            'product_feature_3' => 'Feature 3',
            'product_feature_4' => 'Feature 4',
            'product_feature_5' => 'Feature 5',
            'product_feature_6' => 'Feature 6',
            'product_fallback_name' => 'Product name (on cover)',
            'register_eyebrow' => 'Eyebrow',
            'register_title' => 'Title',
            'register_body' => 'Body',
            'register_cta_label' => 'CTA label',
            'register_counter_label' => 'Counter label',
            'unboxing_eyebrow' => 'Eyebrow',
            'unboxing_title_line1' => 'Title line 1',
            'unboxing_title_line2' => 'Title line 2',
            'unboxing_body' => 'Body',
            'unboxing_cta_label' => 'CTA label',
            'unboxing_step_1_title' => 'Step 1 title',
            'unboxing_step_1_desc' => 'Step 1 description',
            'unboxing_step_2_title' => 'Step 2 title',
            'unboxing_step_2_desc' => 'Step 2 description',
            'unboxing_step_3_title' => 'Step 3 title (brand)',
            'unboxing_step_3_desc' => 'Step 3 description',
            'unboxing_step_4_title' => 'Step 4 title (brand)',
            'unboxing_step_4_desc' => 'Step 4 description',
            'unboxing_step_5_title' => 'Step 5 title (brand)',
            'unboxing_step_5_desc' => 'Step 5 description',
            'unboxing_step_6_title' => 'Step 6 title (brand)',
            'unboxing_step_6_desc' => 'Step 6 description',
            'circle_eyebrow' => 'Eyebrow',
            'circle_title_prefix' => 'Title prefix',
            'circle_title_brand' => 'Title brand name',
            'circle_body' => 'Body',
            'circle_cta_label' => 'CTA label',
            'circle_benefit_1_title' => 'Benefit 1 title',
            'circle_benefit_1_desc' => 'Benefit 1 description',
            'circle_benefit_2_title' => 'Benefit 2 title',
            'circle_benefit_2_desc' => 'Benefit 2 description',
            'circle_benefit_3_title' => 'Benefit 3 title',
            'circle_benefit_3_desc' => 'Benefit 3 description',
            'circle_benefit_4_title' => 'Benefit 4 title',
            'circle_benefit_4_desc' => 'Benefit 4 description',
            'circle_benefit_5_title' => 'Benefit 5 title',
            'circle_benefit_5_desc' => 'Benefit 5 description',
            'circle_benefit_6_title' => 'Benefit 6 title',
            'circle_benefit_6_desc' => 'Benefit 6 description',
            'content_card_1_eye' => 'Card 1 eyebrow',
            'content_card_1_title' => 'Card 1 title',
            'content_card_1_link' => 'Card 1 link',
            'content_card_2_eye' => 'Card 2 eyebrow',
            'content_card_2_title' => 'Card 2 title',
            'content_card_2_desc' => 'Card 2 description',
            'content_card_2_link' => 'Card 2 link',
            'content_card_3_eye' => 'Card 3 eyebrow',
            'content_card_3_title' => 'Card 3 title',
            'content_card_3_desc' => 'Card 3 description',
            'content_card_3_link' => 'Card 3 link',
            'content_card_4_eye' => 'Card 4 eyebrow',
            'content_card_4_title' => 'Card 4 title',
            'content_card_4_desc' => 'Card 4 description',
            'content_card_4_link' => 'Card 4 link',
            'manifesto_line' => 'Manifesto line',
            'newsletter_eyebrow' => 'Eyebrow',
            'newsletter_title_line1' => 'Title line 1',
            'newsletter_title_line2' => 'Title line 2',
            'newsletter_body' => 'Body',
        ];
    }

    private function applyImages(Request $request, HomeContent $page): void
    {
        $changes = [];

        foreach (HomeContent::IMAGE_SLOTS as $slot => $column) {
            if ($request->hasFile("{$slot}_image")) {
                $this->deleteStoredImage($page->getAttribute($column));
                $file = $request->file("{$slot}_image");
                $changes[$column] = $file instanceof UploadedFile
                    ? $file->store('home-content', 'public')
                    : null;
            } elseif ($request->boolean("{$slot}_remove_image")) {
                $this->deleteStoredImage($page->getAttribute($column));
                $changes[$column] = null;
            }
        }

        if ($changes !== []) {
            $page->updateWithoutTranslating($changes);
        }
    }

    /**
     * @return array<string, string|null>
     */
    private function fallbackImages(): array
    {
        return [
            'story_panel' => null,
            'antwerp' => Imagery::assetUrl('antwerp-cityscape'),
        ];
    }

    private function imageUrl(mixed $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    private function deleteStoredImage(mixed $path): void
    {
        if (! is_string($path) || $path === '') {
            return;
        }

        Storage::disk('public')->delete($path);
    }

    /**
     * @return list<string>
     */
    private function translationLocales(): array
    {
        return array_values(config('maison.locales'));
    }
}
