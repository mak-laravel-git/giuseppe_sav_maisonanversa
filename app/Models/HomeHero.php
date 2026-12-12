<?php

namespace App\Models;

use App\Enums\HomeHeroAction;
use App\Enums\HomeHeroMediaType;
use App\Models\Concerns\TranslatesWithDeepL;
use App\Support\Media\HeroMedia;
use Illuminate\Database\Eloquent\Model;

class HomeHero extends Model
{
    use TranslatesWithDeepL;

    /**
     * @var list<string>
     */
    public const SLOTS = ['primary', 'secondary', 'tertiary'];

    /**
     * The wordmark stays the stored spelling in every language.
     *
     * @var list<string>
     */
    public const UNTRANSLATED_COLUMNS = [
        'title',
        'title_accent',
    ];

    /**
     * Copy edited manually per locale (NL on the row; EN/FR in translations).
     * DeepL is not used for the home hero. Tagline stays a shared brand line.
     *
     * @var list<string>
     */
    public const LOCALIZED_COLUMNS = [
        'eyebrow',
        'counter_line_one',
        'counter_line_two',
        'primary_label',
        'secondary_label',
        'tertiary_label',
    ];

    /**
     * @var list<string>
     */
    public const TRANSLATION_COLUMNS = self::LOCALIZED_COLUMNS;

    /**
     * @var list<string>
     */
    protected array $translatable = self::LOCALIZED_COLUMNS;

    /**
     * @var list<string>
     */
    protected array $translationExcept = [
        'image_path',
        ...self::UNTRANSLATED_COLUMNS,
        'primary_action',
        'primary_target',
        'secondary_action',
        'secondary_target',
        'tertiary_action',
        'tertiary_target',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'image_path',
        'media_type',
        'video_desktop_mp4_path',
        'video_desktop_webm_path',
        'poster_desktop_path',
        'video_mobile_mp4_path',
        'video_mobile_webm_path',
        'poster_mobile_path',
        'eyebrow',
        'title',
        'title_accent',
        'tagline',
        'show_counter',
        'counter_line_one',
        'counter_line_two',
        'primary_label',
        'primary_action',
        'primary_target',
        'secondary_label',
        'secondary_action',
        'secondary_target',
        'tertiary_label',
        'tertiary_action',
        'tertiary_target',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'media_type' => HomeHeroMediaType::class,
            'show_counter' => 'boolean',
            'primary_action' => HomeHeroAction::class,
            'secondary_action' => HomeHeroAction::class,
            'tertiary_action' => HomeHeroAction::class,
        ];
    }

    public static function current(): self
    {
        $existing = static::query()->first();

        if ($existing !== null) {
            return $existing;
        }

        return static::query()->create(static::defaults());
    }

    public function heroMedia(): HeroMedia
    {
        return new HeroMedia($this, 'home-heroes');
    }

    /**
     * A video background needs at least the desktop MP4 and its poster.
     */
    public function hasPlayableVideo(): bool
    {
        return $this->heroMedia()->hasPlayableVideo();
    }

    /**
     * Home hero copy is written by hand in NL / EN / FR. Never queue DeepL.
     */
    public function dispatchDeepLTranslation(?array $onlyLocales = null, ?array $onlyColumns = null, bool $force = false): void
    {
        //
    }

    /**
     * Default NL hero copy. EN/FR are written by hand in admin.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'image_path' => null,
            'media_type' => HomeHeroMediaType::Image,
            'eyebrow' => 'Antwerp, Belgium — Founding Edition 2026',
            'title' => 'Maison',
            'title_accent' => 'Anversa',
            'tagline' => 'European Heritage Sports & Lifestyle House',
            'show_counter' => true,
            'counter_line_one' => 'Nummers nog',
            'counter_line_two' => 'beschikbaar',
            'primary_label' => 'Discover Heritage Nº 001 →',
            'primary_action' => HomeHeroAction::FoundingProduct,
            'primary_target' => null,
            'secondary_label' => 'Enter the House',
            'secondary_action' => HomeHeroAction::MaisonPage,
            'secondary_target' => 'house',
            'tertiary_label' => 'Heritage Letter',
            'tertiary_action' => HomeHeroAction::Newsletter,
            'tertiary_target' => null,
        ];
    }
}
