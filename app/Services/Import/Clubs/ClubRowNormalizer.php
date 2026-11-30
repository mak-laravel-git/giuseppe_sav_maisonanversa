<?php

namespace App\Services\Import\Clubs;

use App\Enums\ClubImportError;
use App\Enums\ClubImportWarning;
use App\Enums\SessionSport;
use App\Support\SpreadsheetText;
use Illuminate\Support\Str;

/**
 * Cleans the cells of one row into club attributes. Empty cells are left out, so
 * they never overwrite what a club already has.
 */
class ClubRowNormalizer
{
    /** Longest value per column, matching the admin form. */
    private const LIMITS = [
        'name' => 255,
        'street' => 255,
        'postal_code' => 20,
        'city' => 255,
        'country' => 255,
        'website' => 255,
        'email' => 255,
        'phone' => 50,
        'instagram' => 255,
        'status' => 100,
        'notes' => 5000,
    ];

    /** Country names as they appear in Dutch, French, German and English lists. */
    private const COUNTRIES = [
        'belgie' => 'BE', 'belgium' => 'BE', 'belgique' => 'BE', 'belgien' => 'BE',
        'netherlands' => 'NL', 'thenetherlands' => 'NL', 'nederland' => 'NL', 'holland' => 'NL', 'paysbas' => 'NL', 'niederlande' => 'NL',
        'france' => 'FR', 'frankrijk' => 'FR', 'frankreich' => 'FR',
        'germany' => 'DE', 'duitsland' => 'DE', 'allemagne' => 'DE', 'deutschland' => 'DE',
        'luxembourg' => 'LU', 'luxemburg' => 'LU',
        'unitedkingdom' => 'GB', 'uk' => 'GB', 'verenigdkoninkrijk' => 'GB', 'royaumeuni' => 'GB',
        'spain' => 'ES', 'spanje' => 'ES', 'espagne' => 'ES', 'spanien' => 'ES',
        'italy' => 'IT', 'italie' => 'IT', 'italien' => 'IT',
        'switzerland' => 'CH', 'zwitserland' => 'CH', 'suisse' => 'CH', 'schweiz' => 'CH',
        'austria' => 'AT', 'oostenrijk' => 'AT', 'autriche' => 'AT',
        'portugal' => 'PT',
    ];

    private const BOTH_SPORTS = ['both', 'beide', 'lesdeux', 'allebei'];

    private const INSTAGRAM_PAGES = ['p', 'reel', 'reels', 'tv', 'stories', 'explore'];

    /**
     * @param  array<string, string>  $cells  Keyed by sheet column.
     * @param  list<string>  $broken  Columns holding a formula or a spreadsheet error instead of a value.
     * @return array{
     *     values: array<string, mixed>,
     *     errors: list<array{code: string, parameters: array<string, string|int>}>,
     *     warnings: list<string>
     * }
     */
    public function normalize(array $cells, array $broken = []): array
    {
        $values = [];
        $errors = [];
        $warnings = [];

        foreach ($cells as $column => $cell) {
            if ($column === 'id' || ! in_array($column, ClubSheetColumns::COLUMNS, true)) {
                continue;
            }

            if (in_array($column, $broken, true)) {
                $errors[] = $this->error(ClubImportError::Formula, ['column' => $column]);

                continue;
            }

            $text = SpreadsheetText::unescape($cell);
            $text = $column === 'notes' ? trim(str_replace(["\r\n", "\r"], "\n", $text)) : Str::squish($text);

            if ($text === '') {
                continue;
            }

            $limit = self::LIMITS[$column] ?? null;

            if ($limit !== null && mb_strlen($text) > $limit) {
                $errors[] = $this->error(ClubImportError::TooLong, ['column' => $column, 'max' => $limit]);

                continue;
            }

            [$value, $problem] = match ($column) {
                'sport' => $this->sports($text),
                'country' => $this->country($text),
                'website' => $this->website($text),
                'email' => filter_var($text, FILTER_VALIDATE_EMAIL) === false
                    ? [null, ClubImportError::EmailInvalid]
                    : [$text, null],
                // A phone number saved as a number shows up as 3.247E+10.
                'phone' => preg_match('/^\d+([.,]\d+)?E\+?\d+$/i', $text) === 1
                    ? [null, ClubImportError::PhoneInvalid]
                    : [$text, null],
                'instagram' => $this->instagram($text),
                'number_of_courts' => $this->courts($text),
                default => [$text, null],
            };

            if ($problem !== null) {
                $errors[] = $this->error($problem, ['value' => Str::limit($text, 60)]);

                continue;
            }

            if ($column === 'phone' && preg_match('/^\s*[+0(]/', $text) !== 1) {
                $warnings[] = ClubImportWarning::PhoneWithoutPrefix->value;
            }

            $values[ClubSheetColumns::ATTRIBUTES[$column] ?? $column] = $value;
        }

        return ['values' => $values, 'errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * @return array{0: list<string>|null, 1: ClubImportError|null}
     */
    private function sports(string $text): array
    {
        $letters = (string) preg_replace('/[^a-z]+/', '', Str::lower(Str::ascii($text)));
        $all = array_column(SessionSport::cases(), 'value');
        $both = in_array($letters, self::BOTH_SPORTS, true)
            || (str_contains($letters, SessionSport::Padel->value) && str_contains($letters, SessionSport::Tennis->value));

        if ($both) {
            return [$all, null];
        }

        return in_array($letters, $all, true) ? [[$letters], null] : [null, ClubImportError::SportInvalid];
    }

    /**
     * @return array{0: string|null, 1: ClubImportError|null}
     */
    private function country(string $text): array
    {
        $letters = (string) preg_replace('/[^a-z]+/', '', Str::lower(Str::ascii($text)));

        if (isset(self::COUNTRIES[$letters])) {
            return [self::COUNTRIES[$letters], null];
        }

        return preg_match('/^[a-z]{2}$/i', $text) === 1
            ? [Str::upper($text), null]
            : [null, ClubImportError::CountryUnknown];
    }

    /**
     * @return array{0: string|null, 1: ClubImportError|null}
     */
    private function website(string $text): array
    {
        $url = preg_match('#^[a-z][a-z0-9+.-]*://#i', $text) === 1 ? $text : 'https://'.$text;
        $parts = parse_url($url);
        $valid = ! str_contains($url, ' ')
            && is_array($parts)
            && in_array(Str::lower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ! isset($parts['user'])
            && preg_match('/^[^.@]+(\.[^.@]+)+$/', $parts['host'] ?? '') === 1;

        return $valid && mb_strlen($url) <= self::LIMITS['website']
            ? [$url, null]
            : [null, ClubImportError::WebsiteInvalid];
    }

    /**
     * A handle, an @handle or a profile address all become the handle.
     *
     * @return array{0: string|null, 1: ClubImportError|null}
     */
    private function instagram(string $text): array
    {
        $handle = (string) preg_replace('#^(https?://)?(www\.)?instagram\.com/#i', '', $text);
        $handle = ltrim(Str::before(Str::before($handle, '?'), '/'), '@');

        // A link to a post or a story names no profile.
        return preg_match('/^[A-Za-z0-9._]{1,30}$/', $handle) === 1
            && ! in_array(Str::lower($handle), self::INSTAGRAM_PAGES, true)
            ? [$handle, null]
            : [null, ClubImportError::InstagramInvalid];
    }

    /**
     * @return array{0: int|null, 1: ClubImportError|null}
     */
    private function courts(string $text): array
    {
        return preg_match('/^\d{1,3}([.,]0+)?$/', $text) === 1 && (int) $text <= 200
            ? [(int) $text, null]
            : [null, ClubImportError::CourtsInvalid];
    }

    /**
     * @param  array<string, string|int>  $parameters
     * @return array{code: string, parameters: array<string, string|int>}
     */
    private function error(ClubImportError $error, array $parameters = []): array
    {
        return ['code' => $error->value, 'parameters' => $parameters];
    }
}
