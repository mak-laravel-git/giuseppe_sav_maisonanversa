<?php

namespace App\Support;

use App\Models\HomeContent;
use Illuminate\Support\Facades\Storage;

class HomeContentPresenter
{
    /**
     * Nested storefront payload. Hidden sections are null.
     *
     * @return array<string, mixed>
     */
    public function toStorefront(HomeContent $page, string $locale): array
    {
        return [
            'marquee' => $page->marquee_visible ? [
                'items' => [
                    $page->copy('marquee_item_1', $locale),
                    $page->copy('marquee_item_2', $locale),
                    $page->copy('marquee_item_3', $locale),
                    $page->copy('marquee_item_4', $locale),
                    $page->copy('marquee_item_5', $locale),
                    $page->copy('marquee_item_6', $locale),
                    $page->copy('marquee_item_7', $locale),
                    $page->copy('marquee_item_8', $locale),
                ],
            ] : null,
            'intro' => $page->intro_visible ? [
                'eyebrow' => $page->copy('intro_eyebrow', $locale),
                'quote' => $page->copy('intro_quote', $locale),
            ] : null,
            'story' => $page->story_visible ? [
                'eyebrow' => $page->copy('story_eyebrow', $locale),
                'title' => $page->copy('story_title', $locale),
                'body' => $page->copy('story_body', $locale),
                'ctaLabel' => $page->copy('story_cta_label', $locale),
                'panelBrand' => $page->copy('story_panel_brand', $locale),
                'panelTagline' => $page->copy('story_panel_tagline', $locale),
                'panelLocation' => $page->copy('story_panel_location', $locale),
                'panelImageUrl' => $this->imageUrl($page->story_panel_image_path),
                'values' => [
                    [
                        'title' => $page->copy('story_value_1_title', $locale),
                        'desc' => $page->copy('story_value_1_desc', $locale),
                    ],
                    [
                        'title' => $page->copy('story_value_2_title', $locale),
                        'desc' => $page->copy('story_value_2_desc', $locale),
                    ],
                    [
                        'title' => $page->copy('story_value_3_title', $locale),
                        'desc' => $page->copy('story_value_3_desc', $locale),
                    ],
                    [
                        'title' => $page->copy('story_value_4_title', $locale),
                        'desc' => $page->copy('story_value_4_desc', $locale),
                    ],
                ],
            ] : null,
            'antwerp' => $page->antwerp_visible ? [
                'eyebrow' => $page->copy('antwerp_eyebrow', $locale),
                'title' => $page->copy('antwerp_title', $locale),
                'body' => $page->copy('antwerp_body', $locale),
                'stat1Line1' => $page->copy('antwerp_stat_1_line1', $locale),
                'stat1Line2' => $page->copy('antwerp_stat_1_line2', $locale),
                'stat2Line1' => $page->copy('antwerp_stat_2_line1', $locale),
                'stat2Line2' => $page->copy('antwerp_stat_2_line2', $locale),
                'stat3Line1' => $page->copy('antwerp_stat_3_line1', $locale),
                'imageAlt' => $page->copy('antwerp_image_alt', $locale),
                'imageCaption' => $page->copy('antwerp_image_caption', $locale),
                'imageUrl' => $this->imageUrl($page->antwerp_image_path),
            ] : null,
            'product' => $page->product_visible ? [
                'eyebrow' => $page->copy('product_eyebrow', $locale),
                'titleLine1' => $page->copy('product_title_line1', $locale),
                'titleLine2' => $page->copy('product_title_line2', $locale),
                'titleLine3' => $page->copy('product_title_line3', $locale),
                'intro' => $page->copy('product_fallback_intro', $locale),
                'ctaLabel' => $page->copy('product_cta_label', $locale),
                'coverBrand' => $page->copy('product_cover_brand', $locale),
                'coverLocation' => $page->copy('product_cover_location', $locale),
                'statusAvailable' => $page->copy('product_status_available', $locale),
                'statusComingSoon' => $page->copy('product_status_coming_soon', $locale),
                'statusSoldOut' => $page->copy('product_status_sold_out', $locale),
                'piecesLine1' => $page->copy('product_pieces_line1', $locale),
                'piecesLine2' => $page->copy('product_pieces_line2', $locale),
                'numberedLine1' => $page->copy('product_numbered_line1', $locale),
                'numberedLine2' => $page->copy('product_numbered_line2', $locale),
                'name' => $page->copy('product_fallback_name', $locale),
                'features' => array_values(array_filter([
                    $page->copy('product_feature_1', $locale),
                    $page->copy('product_feature_2', $locale),
                    $page->copy('product_feature_3', $locale),
                    $page->copy('product_feature_4', $locale),
                    $page->copy('product_feature_5', $locale),
                    $page->copy('product_feature_6', $locale),
                ], fn (string $feature): bool => $feature !== '')),
            ] : null,
            'register' => $page->register_visible ? [
                'eyebrow' => $page->copy('register_eyebrow', $locale),
                'title' => $page->copy('register_title', $locale),
                'body' => $page->copy('register_body', $locale),
                'ctaLabel' => $page->copy('register_cta_label', $locale),
                'counterLabel' => $page->copy('register_counter_label', $locale),
            ] : null,
            'unboxing' => $page->unboxing_visible ? [
                'eyebrow' => $page->copy('unboxing_eyebrow', $locale),
                'titleLine1' => $page->copy('unboxing_title_line1', $locale),
                'titleLine2' => $page->copy('unboxing_title_line2', $locale),
                'body' => $page->copy('unboxing_body', $locale),
                'ctaLabel' => $page->copy('unboxing_cta_label', $locale),
                'steps' => [
                    [
                        'number' => '01',
                        'title' => $page->copy('unboxing_step_1_title', $locale),
                        'desc' => $page->copy('unboxing_step_1_desc', $locale),
                    ],
                    [
                        'number' => '02',
                        'title' => $page->copy('unboxing_step_2_title', $locale),
                        'desc' => $page->copy('unboxing_step_2_desc', $locale),
                    ],
                    [
                        'number' => '03',
                        'title' => $page->copy('unboxing_step_3_title', $locale),
                        'desc' => $page->copy('unboxing_step_3_desc', $locale),
                    ],
                    [
                        'number' => '04',
                        'title' => $page->copy('unboxing_step_4_title', $locale),
                        'desc' => $page->copy('unboxing_step_4_desc', $locale),
                    ],
                    [
                        'number' => '05',
                        'title' => $page->copy('unboxing_step_5_title', $locale),
                        'desc' => $page->copy('unboxing_step_5_desc', $locale),
                    ],
                    [
                        'number' => '06',
                        'title' => $page->copy('unboxing_step_6_title', $locale),
                        'desc' => $page->copy('unboxing_step_6_desc', $locale),
                    ],
                ],
            ] : null,
            'circle' => $page->circle_visible ? [
                'eyebrow' => $page->copy('circle_eyebrow', $locale),
                'titlePrefix' => $page->copy('circle_title_prefix', $locale),
                'titleBrand' => $page->copy('circle_title_brand', $locale),
                'body' => $page->copy('circle_body', $locale),
                'ctaLabel' => $page->copy('circle_cta_label', $locale),
                'benefits' => [
                    [
                        'icon' => '→',
                        'title' => $page->copy('circle_benefit_1_title', $locale),
                        'desc' => $page->copy('circle_benefit_1_desc', $locale),
                    ],
                    [
                        'icon' => '◈',
                        'title' => $page->copy('circle_benefit_2_title', $locale),
                        'desc' => $page->copy('circle_benefit_2_desc', $locale),
                    ],
                    [
                        'icon' => '✦',
                        'title' => $page->copy('circle_benefit_3_title', $locale),
                        'desc' => $page->copy('circle_benefit_3_desc', $locale),
                    ],
                    [
                        'icon' => '⬡',
                        'title' => $page->copy('circle_benefit_4_title', $locale),
                        'desc' => $page->copy('circle_benefit_4_desc', $locale),
                    ],
                    [
                        'icon' => '◎',
                        'title' => $page->copy('circle_benefit_5_title', $locale),
                        'desc' => $page->copy('circle_benefit_5_desc', $locale),
                    ],
                    [
                        'icon' => '★',
                        'title' => $page->copy('circle_benefit_6_title', $locale),
                        'desc' => $page->copy('circle_benefit_6_desc', $locale),
                    ],
                ],
            ] : null,
            'contentGrid' => $page->content_grid_visible ? [
                'cards' => [
                    [
                        'to' => 'story',
                        'asset' => 'atelier-workshop',
                        'eye' => $page->copy('content_card_1_eye', $locale),
                        'title' => $page->copy('content_card_1_title', $locale),
                        'desc' => null,
                        'link' => $page->copy('content_card_1_link', $locale),
                    ],
                    [
                        'to' => 'journal',
                        'asset' => 'heritage-001-lifestyle-court',
                        'eye' => $page->copy('content_card_2_eye', $locale),
                        'title' => $page->copy('content_card_2_title', $locale),
                        'desc' => $page->copy('content_card_2_desc', $locale),
                        'link' => $page->copy('content_card_2_link', $locale),
                    ],
                    [
                        'to' => 'corner',
                        'asset' => 'heritage-001-detail-gravure',
                        'eye' => $page->copy('content_card_3_eye', $locale),
                        'title' => $page->copy('content_card_3_title', $locale),
                        'desc' => $page->copy('content_card_3_desc', $locale),
                        'link' => $page->copy('content_card_3_link', $locale),
                    ],
                    [
                        'to' => 'story',
                        'asset' => 'heritage-001-front',
                        'eye' => $page->copy('content_card_4_eye', $locale),
                        'title' => $page->copy('content_card_4_title', $locale),
                        'desc' => $page->copy('content_card_4_desc', $locale),
                        'link' => $page->copy('content_card_4_link', $locale),
                    ],
                ],
            ] : null,
            'manifesto' => $page->manifesto_visible ? [
                'line' => $page->copy('manifesto_line', $locale),
            ] : null,
            'newsletter' => $page->newsletter_visible ? [
                'eyebrow' => $page->copy('newsletter_eyebrow', $locale),
                'titleLine1' => $page->copy('newsletter_title_line1', $locale),
                'titleLine2' => $page->copy('newsletter_title_line2', $locale),
                'body' => $page->copy('newsletter_body', $locale),
            ] : null,
        ];
    }

    private function imageUrl(mixed $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return Storage::disk('public')->url($path);
    }
}
