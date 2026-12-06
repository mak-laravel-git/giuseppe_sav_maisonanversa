<?php

namespace App\Models;

use Database\Factories\ContactPageContentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The editable copy of the contact page "conversation with the House", one row
 * per locale. Every column is optional: an empty column falls back to the house
 * default for that locale, so a fresh install reads exactly like the client brief.
 */
class ContactPageContent extends Model
{
    /** @use HasFactory<ContactPageContentFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    public const LOCALES = ['nl', 'en', 'fr'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'locale',
        'greeting_morning',
        'greeting_afternoon',
        'greeting_evening',
        'bubble_text',
        'direct_rows',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direct_rows' => 'array',
        ];
    }

    /**
     * The copy for one locale, with the house defaults filled in for anything
     * the admin left empty.
     *
     * @return array{
     *     greeting: array{morning: string, afternoon: string, evening: string},
     *     bubble: string,
     *     direct: list<array{label: string, value: string}>
     * }
     */
    public static function forLocale(string $locale, ?SiteSetting $site = null): array
    {
        $locale = in_array($locale, self::LOCALES, true) ? $locale : 'nl';
        $defaults = self::defaults($locale, $site ?? SiteSetting::current());
        $row = static::query()->where('locale', $locale)->first();

        return [
            'greeting' => [
                'morning' => filled($row?->greeting_morning) ? $row->greeting_morning : $defaults['greeting']['morning'],
                'afternoon' => filled($row?->greeting_afternoon) ? $row->greeting_afternoon : $defaults['greeting']['afternoon'],
                'evening' => filled($row?->greeting_evening) ? $row->greeting_evening : $defaults['greeting']['evening'],
            ],
            'bubble' => filled($row?->bubble_text) ? $row->bubble_text : $defaults['bubble'],
            'direct' => self::cleanRows($row?->direct_rows ?? []) ?: $defaults['direct'],
        ];
    }

    /**
     * The values the admin form starts from: what is stored, or the default.
     *
     * @return array<string, array{
     *     greeting_morning: string,
     *     greeting_afternoon: string,
     *     greeting_evening: string,
     *     bubble_text: string,
     *     direct_rows: list<array{label: string, value: string}>
     * }>
     */
    public static function editable(): array
    {
        $site = SiteSetting::current();
        $editable = [];

        foreach (self::LOCALES as $locale) {
            $copy = self::forLocale($locale, $site);

            $editable[$locale] = [
                'greeting_morning' => $copy['greeting']['morning'],
                'greeting_afternoon' => $copy['greeting']['afternoon'],
                'greeting_evening' => $copy['greeting']['evening'],
                'bubble_text' => $copy['bubble'],
                'direct_rows' => $copy['direct'],
            ];
        }

        return $editable;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return list<array{label: string, value: string}>
     */
    public static function cleanRows(array $rows): array
    {
        $clean = [];

        foreach ($rows as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));

            if ($label !== '' && $value !== '') {
                $clean[] = ['label' => $label, 'value' => $value];
            }
        }

        return $clean;
    }

    /**
     * @return array{
     *     greeting: array{morning: string, afternoon: string, evening: string},
     *     bubble: string,
     *     direct: list<array{label: string, value: string}>
     * }
     */
    private static function defaults(string $locale, SiteSetting $site): array
    {
        return match ($locale) {
            'en' => [
                'greeting' => [
                    'morning' => 'Good morning from Antwerp',
                    'afternoon' => 'Good afternoon from Antwerp',
                    'evening' => 'Good evening from Antwerp',
                ],
                'bubble' => 'Every question gets a personal answer from someone at the House. Choose on the right what your question is about, or write us a message.',
                'direct' => [
                    ['label' => 'General', 'value' => $site->email_hello],
                    ['label' => 'Press', 'value' => $site->email_press],
                    ['label' => 'Reply', 'value' => 'Within 24 hours on working days'],
                    ['label' => 'House', 'value' => 'Antwerp, Belgium'],
                ],
            ],
            'fr' => [
                'greeting' => [
                    'morning' => 'Bonjour d’Anvers',
                    'afternoon' => 'Bon après-midi d’Anvers',
                    'evening' => 'Bonsoir d’Anvers',
                ],
                'bubble' => 'Chaque question reçoit une réponse personnelle de quelqu’un de la Maison. Choisissez à droite le sujet de votre question, ou écrivez-nous un message.',
                'direct' => [
                    ['label' => 'Général', 'value' => $site->email_hello],
                    ['label' => 'Presse', 'value' => $site->email_press],
                    ['label' => 'Réponse', 'value' => 'Sous 24 heures les jours ouvrables'],
                    ['label' => 'Maison', 'value' => 'Anvers, Belgique'],
                ],
            ],
            default => [
                'greeting' => [
                    'morning' => 'Goedemorgen uit Antwerpen',
                    'afternoon' => 'Goedemiddag uit Antwerpen',
                    'evening' => 'Goedenavond uit Antwerpen',
                ],
                'bubble' => 'Elke vraag krijgt bij ons een persoonlijk antwoord, van iemand van het Huis. Kies rechts waar je vraag over gaat, of schrijf ons een bericht.',
                'direct' => [
                    ['label' => 'Algemeen', 'value' => $site->email_hello],
                    ['label' => 'Pers', 'value' => $site->email_press],
                    ['label' => 'Antwoord', 'value' => 'Binnen 24 uur op werkdagen'],
                    ['label' => 'Huis', 'value' => 'Antwerpen, België'],
                ],
            ],
        };
    }
}
