<?php

namespace App\Models;

use Database\Factories\BagContentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The editable wording of the shopping bag, one row per locale, entered
 * separately for each language (never machine-translated). Every column is
 * optional: an empty column falls back to the house wording for that locale,
 * which lives in lang/*.json under the English source text. Messages that carry
 * a variable (errors, the hold countdown) stay in the language files.
 */
class BagContent extends Model
{
    /** @use HasFactory<BagContentFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    public const LOCALES = ['nl', 'en', 'fr'];

    /**
     * Each editable field with the English source text its house default is
     * looked up under.
     *
     * @var array<string, string>
     */
    public const FIELDS = [
        'title' => 'Your bag',
        'empty_message' => 'Your bag is empty.',
        'empty_link_label' => 'Discover Heritage Nº 001',
        'gift_label' => 'This is a gift',
        'gift_helper' => 'With a handwritten card and a packing slip without prices.',
        'gift_placeholder' => 'Your message for the card',
        'ritual_heading' => 'Complete the ritual',
        'shipping_line' => 'Shipping within the EU',
        'payment_line' => 'Secure payment · Bancontact · Apple Pay · Google Pay · Card',
        'continue_label' => 'Continue shopping',
        'checkout_label' => 'Checkout',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'locale',
        'title',
        'empty_message',
        'empty_link_label',
        'gift_label',
        'gift_helper',
        'gift_placeholder',
        'ritual_heading',
        'shipping_line',
        'payment_line',
        'continue_label',
        'checkout_label',
    ];

    /**
     * The wording for one locale, with the house default filled in for anything
     * the admin left empty.
     *
     * @return array<string, string>
     */
    public static function forLocale(string $locale): array
    {
        $locale = in_array($locale, self::LOCALES, true) ? $locale : 'nl';
        $row = static::query()->where('locale', $locale)->first();
        $texts = [];

        foreach (self::FIELDS as $field => $source) {
            $texts[$field] = filled($row?->{$field}) ? $row->{$field} : __($source, [], $locale);
        }

        return $texts;
    }

    /**
     * The values the admin form starts from for every locale: what is stored, or
     * the house default.
     *
     * @return array<string, array<string, string>>
     */
    public static function editable(): array
    {
        $editable = [];

        foreach (self::LOCALES as $locale) {
            $editable[$locale] = self::forLocale($locale);
        }

        return $editable;
    }
}
