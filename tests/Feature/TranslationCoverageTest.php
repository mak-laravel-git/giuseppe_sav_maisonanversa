<?php

use App\Models\SiteSetting;
use Illuminate\Support\Facades\File;

/*
 * lang/nl.json and lang/fr.json are keyed by English text and English has no dictionary, so a
 * key that is Dutch or missing silently renders Dutch on the other languages. These tests read
 * the keys back out of the source (PHP, Blade and the public React pages) and fail on that.
 * The admin screens have their own tests at the end of this file; the Maison components are
 * covered by ShellTranslationKeysTest.
 */

/** Brand names that read the same in every language and carry no dictionary entry. */
const COVERAGE_BRAND_KEYS = [
    'Atelier',
    'Club Corner',
    'Founding Circle',
    'Founding Edition',
    'Heritage Certificate',
    'Heritage Letter',
    'Heritage № 001',
    'Heritage Nº 001',
    'Heritage Passport',
    'Heritage brochures',
    'Journal',
    'Maison Anversa',
    'The',
];

/** Language names are written in their own language on every admin screen. */
const COVERAGE_LANGUAGE_NAMES = ['NL', 'EN', 'FR', 'English', 'Nederlands', 'Français'];

/** Dutch function words that never occur in an English source key. */
const COVERAGE_DUTCH_WORDS = ['het', 'een', 'voor', 'niet', 'jouw', 'wij', 'bent', 'wordt', 'heeft', 'deze', 'geen', 'naar', 'ook', 'maar'];

/**
 * @return array<string, mixed>
 */
function coverageDictionary(string $locale): array
{
    return json_decode(File::get(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Every literal `__('…')` / `t('…')` key outside the admin screens, grouped by file.
 *
 * @return array<string, list<string>>
 */
function coveragePublicKeys(): array
{
    $skip = [
        '/pages/admin/', '/components/admin/', '/Controllers/Admin/', '/Requests/Admin/', '/Monitoring/', '/Console/',
        '/resources/js/actions/', '/resources/js/routes/', '/resources/js/wayfinder/', '/pages/settings/',
        '/components/ui/', '/pages/dashboard.tsx', '/components/app-sidebar.tsx',
    ];

    $keys = [];

    foreach (['app', 'resources/views', 'resources/js'] as $directory) {
        foreach (File::allFiles(base_path($directory)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            if (! in_array($file->getExtension(), ['php', 'ts', 'tsx'], true)
                || collect($skip)->contains(fn (string $part): bool => str_contains($path, $part))) {
                continue;
            }

            $contents = $file->getContents();
            preg_match_all("/(?:\\b__|\\bt)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $contents, $single);
            preg_match_all('/(?:\b__|\bt)\(\s*"((?:[^"\\\\]|\\\\.)*)"/', $contents, $double);

            $found = collect([...$single[1], ...$double[1]])
                ->map(fn (string $key): string => stripcslashes($key))
                ->reject(fn (string $key): bool => coverageKeyIsOnlyPlaceholders($key))
                ->unique()
                ->values()
                ->all();

            if ($found !== []) {
                $keys[str_replace('\\', '/', $file->getRelativePathname())] = $found;
            }
        }
    }

    return $keys;
}

function coverageKeyIsOnlyPlaceholders(string $key): bool
{
    return preg_replace('/:[a-z_]+|\{\{?\w+\}?\}|[\s·—–\-\/|.,]+|\d+/iu', '', $key) === '';
}

test('every key used by the public pages, mails and backend exists in both dictionaries', function (string $locale) {
    $dictionary = coverageDictionary($locale);
    $missing = [];

    foreach (coveragePublicKeys() as $file => $keys) {
        foreach ($keys as $key) {
            if (! in_array($key, COVERAGE_BRAND_KEYS, true) && ! array_key_exists($key, $dictionary)) {
                $missing[] = "{$file}: {$key}";
            }
        }
    }

    expect($missing)->toBe([], "Keys with no {$locale} translation:\n".implode("\n", $missing));
})->with(['nl', 'fr']);

test('no Dutch literal is used as a translation key', function () {
    $dutch = [];

    foreach (coveragePublicKeys() as $file => $keys) {
        foreach ($keys as $key) {
            $words = preg_split('/[^\p{L}]+/u', mb_strtolower($key), -1, PREG_SPLIT_NO_EMPTY);

            if (array_intersect($words, COVERAGE_DUTCH_WORDS) !== []) {
                $dutch[] = "{$file}: {$key}";
            }
        }
    }

    expect($dutch)->toBe([], "Dutch keys leak on every locale except nl:\n".implode("\n", $dutch));
});

test('the dictionaries no longer carry the outdated shop, shipping and atelier copy', function (string $locale) {
    // 30-day returns, worldwide / Benelux / non-EU shipping, a fixed A6 / 24-page passport,
    // an atelier to visit and a phone line were all removed in the November 2026 review.
    $banned = '/30[- ]day return|return within 30|30 dagen retour|retour binnen 30|retour sous 30|retour 30 jours'
        .'|worldwide|wereldwijd|dans le monde entier|benelux|outside europe|buiten europa|hors d.europe'
        .'|\bA6\b|24 pages|24 pagina|atelier visit|our atelier|notre atelier|ons atelier|call us|bel ons|appelez-nous/iu';

    $offenders = [];

    foreach (coverageDictionary($locale) as $key => $value) {
        if (preg_match($banned, $key) === 1 || preg_match($banned, (string) $value) === 1) {
            $offenders[] = $key;
        }
    }

    expect($offenders)->toBe([]);
})->with(['nl', 'fr']);

test('the Dutch opening copy contains no English sentences', function () {
    $source = File::get(resource_path('js/components/maison/opening/opening-data.ts'));
    preg_match('/export const OPENING_COPY.*?\n    nl: \{(.*?)\n    \},\n    en: \{/s', $source, $block);

    expect($block[1] ?? '')->not->toBeEmpty()
        ->toContain('Goedenavond uit Antwerpen')
        ->not->toContain('Good evening')
        ->not->toContain('Limited to {total}')
        ->not->toContain("'The register'")
        ->not->toContain("'Reserved'")
        ->not->toContain('Every lit window')
        ->not->toContain('Welcome to Maison Anversa');
});

test('the contact page offers no atelier visit, appointment or phone line', function () {
    $data = File::get(resource_path('js/components/maison/contact/contact-data.ts'));
    $bureau = File::get(resource_path('js/components/maison/contact/contact-bureau.tsx'));

    foreach ([$data, $bureau] as $source) {
        expect($source)
            ->not->toContain('Call us')
            ->not->toContain('Book an appointment')
            ->not->toContain('Find our atelier')
            ->not->toContain('our atelier');
    }
});

test('the placeholder phone number is not shared with the storefront', function () {
    $share = SiteSetting::current()->toShare();

    expect($share['phone'])->toBeNull()
        ->and($share['phoneHref'])->toBeNull();

    SiteSetting::current()->update(['phone' => '+32123456789']);

    expect(SiteSetting::current()->toShare()['phoneHref'])->toBe('tel:+32123456789');
});

/**
 * Admin labels, grouped by file. Besides literal `t()` / `__()` keys this reads the
 * places that hand a label to `t()` later: breadcrumbs, option lists, `*_LABELS` maps,
 * label helpers and the dashboard cards.
 *
 * @return array<string, list<string>>
 */
function coverageAdminKeys(): array
{
    $files = [
        ...File::allFiles(resource_path('js/pages/admin')),
        ...File::allFiles(resource_path('js/components/admin')),
        ...File::allFiles(resource_path('js/components/notifications')),
        ...File::allFiles(app_path('Http/Controllers/Admin')),
        ...File::allFiles(app_path('Http/Requests/Admin')),
        resource_path('js/pages/dashboard.tsx'),
        resource_path('js/components/app-sidebar.tsx'),
        resource_path('js/components/file-upload.tsx'),
    ];

    $literal = "'((?:[^'\\\\\n]|\\\\.)*)'";
    $keys = [];

    foreach ($files as $file) {
        $path = str_replace('\\', '/', (string) $file);
        $contents = File::get($path);

        preg_match_all('/(?:\b__|\bt)\(\s*'.$literal.'/', $contents, $calls);
        preg_match_all('/(?:\b__|\bt)\(\s*"((?:[^"\\\\]|\\\\.)*)"/', $contents, $doubleQuoted);
        $found = [...$calls[1], ...$doubleQuoted[1]];

        if (str_contains($path, '/resources/js/')) {
            preg_match_all('/\b(?:title|label|description|hint):\s*'.$literal.'/', $contents, $properties);
            preg_match_all('/\breturn '.$literal.';/', $contents, $returns);
            preg_match_all('/(?:_LABELS|statusMap)\b[^=\n]*=\s*\{(.*?)\};/s', $contents, $maps);
            preg_match_all('/:\s*'.$literal.'/', implode("\n", $maps[1]), $mapped);

            // Returns such as 'default' or 'PDF' are codes, and '!text-white' is a class name.
            $returned = array_filter($returns[1], fn (string $value): bool => preg_match('/^\p{Lu}(?!\p{Lu}+$)/u', $value) === 1);
            $properties[1] = array_filter($properties[1], fn (string $value): bool => ! str_starts_with($value, '!'));
            $codes = fn (string $value): bool => preg_match('/^[A-Z]{2,4}$/', $value) === 1;
            $found = [...$found, ...$properties[1], ...$returned, ...array_filter($mapped[1], fn (string $value): bool => ! $codes($value))];
        }

        if (str_ends_with($path, 'DashboardController.php')) {
            preg_match_all("/'(?:key|hintKey)' => ".$literal.'/', $contents, $cards);
            $found = [...$found, ...$cards[1]];
        }

        $keys[str_replace(str_replace('\\', '/', base_path()).'/', '', $path)] = collect($found)
            ->map(fn (string $key): string => stripcslashes($key))
            ->reject(fn (string $key): bool => coverageKeyIsOnlyPlaceholders($key))
            ->unique()
            ->values()
            ->all();
    }

    return $keys;
}

test('every admin label exists in both dictionaries', function (string $locale) {
    $dictionary = coverageDictionary($locale);
    $untranslated = [...COVERAGE_BRAND_KEYS, ...COVERAGE_LANGUAGE_NAMES];
    $missing = [];

    foreach (coverageAdminKeys() as $file => $keys) {
        foreach ($keys as $key) {
            if (! in_array($key, $untranslated, true) && ! array_key_exists($key, $dictionary)) {
                $missing[] = "{$file}: {$key}";
            }
        }
    }

    expect($missing)->toBe([], "Admin labels with no {$locale} translation:\n".implode("\n", $missing));
})->with(['nl', 'fr']);

test('no admin label is written in Dutch', function () {
    $dutch = [];

    foreach (coverageAdminKeys() as $file => $keys) {
        foreach ($keys as $key) {
            $words = preg_split('/[^\p{L}]+/u', mb_strtolower($key), -1, PREG_SPLIT_NO_EMPTY);

            if (array_intersect($words, COVERAGE_DUTCH_WORDS) !== []) {
                $dutch[] = "{$file}: {$key}";
            }
        }
    }

    expect($dutch)->toBe([], "Dutch admin labels show on every locale except nl:\n".implode("\n", $dutch));
});

test('every enum label exists in both dictionaries', function (string $locale) {
    $dictionary = coverageDictionary($locale);
    app()->setLocale('en');
    $missing = [];

    foreach (File::allFiles(app_path('Enums')) as $file) {
        $enum = 'App\\Enums\\'.$file->getFilenameWithoutExtension();

        if (! method_exists($enum, 'label')) {
            continue;
        }

        foreach ($enum::cases() as $case) {
            if (! in_array($case->label(), COVERAGE_BRAND_KEYS, true) && ! array_key_exists($case->label(), $dictionary)) {
                $missing[] = "{$enum}: {$case->label()}";
            }
        }
    }

    expect($missing)->toBe([], "Enum labels with no {$locale} translation:\n".implode("\n", $missing));
})->with(['nl', 'fr']);
