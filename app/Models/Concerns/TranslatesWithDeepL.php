<?php

namespace App\Models\Concerns;

use App\Jobs\TranslateModelJob;
use App\Models\Translation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * @mixin Model
 *
 * @property-read Collection<int, Translation> $translations
 */
trait TranslatesWithDeepL
{
    /**
     * @var list<string>
     */
    private const TRANSLATION_DENY_EXACT = [
        'id',
        'email',
        'password',
        'token',
        'slug',
        'username',
        'name',
        'uuid',
        'locale',
        'status',
        'monogram',
        'gift_message',
        'phone',
        'ip',
        'level',
        'currency',
        'type',
        'sold_out_behavior',
        'remember_token',
        'url',
        'website',
        'href',
    ];

    /**
     * @var list<string>
     */
    private const TRANSLATION_STRING_TYPES = [
        'char',
        'varchar',
        'string',
        'text',
        'tinytext',
        'mediumtext',
        'longtext',
        'clob',
        'nvarchar',
        'ntext',
    ];

    public static function bootTranslatesWithDeepL(): void
    {
        static::created(function (Model $model): void {
            $model->dispatchDeepLTranslation();
        });

        static::updated(function (Model $model): void {
            if ($model->deepLDispatchPaused || ! $model->translationSourceIsDirty()) {
                return;
            }

            $model->dispatchDeepLTranslation(
                null,
                $model->translatesOnlyChangedColumns() ? $model->changedTranslatableColumns() : null,
            );
        });

        static::deleted(function (Model $model): void {
            $model->translations()->delete();
        });
    }

    /**
     * True while {@see updateWithoutTranslating()} runs, so a save does not queue DeepL.
     */
    public bool $deepLDispatchPaused = false;

    /**
     * Saves the attributes like update() but does not queue DeepL for the
     * changed source columns. Observers and other model events still run.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateWithoutTranslating(array $attributes): bool
    {
        $this->deepLDispatchPaused = true;

        try {
            return $this->update($attributes);
        } finally {
            $this->deepLDispatchPaused = false;
        }
    }

    public function initializeTranslatesWithDeepL(): void
    {
        $this->with = array_values(array_unique([
            ...$this->with,
            'translations',
        ]));
    }

    /**
     * @return MorphMany<Translation, $this>
     */
    public function translations(): MorphMany
    {
        return $this->morphMany(Translation::class, 'translatable');
    }

    /**
     * @return list<string>
     */
    public function translatableColumns(): array
    {
        $except = $this->translationExcept ?? [];

        if (property_exists($this, 'translatable') && is_array($this->translatable)) {
            return array_values(array_diff($this->translatable, $except));
        }

        return collect(Schema::getColumns($this->getTable()))
            ->filter(function (array $column) use ($except): bool {
                $name = $column['name'];
                $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));

                if (! in_array($type, self::TRANSLATION_STRING_TYPES, true)) {
                    return false;
                }

                if (in_array($name, $except, true) || $this->isDeniedTranslationColumn($name)) {
                    return false;
                }

                return true;
            })
            ->pluck('name')
            ->values()
            ->all();
    }

    public function translated(string $column, ?string $locale = null): string
    {
        $source = (string) ($this->getAttribute($column) ?? '');
        $locale ??= app()->getLocale();
        $sourceLocale = $this->translationSourceLocale($column);

        if ($source === '' || $locale === $sourceLocale) {
            return $source;
        }

        $this->loadMissing('translations');

        $row = $this->translations->first(
            fn (Translation $translation): bool => $translation->locale === $locale
                && $translation->column === $column,
        );

        return filled($row?->value) ? (string) $row->value : $source;
    }

    /**
     * @return array<string, string>
     */
    public function translationPayload(?string $locale = null): array
    {
        return collect($this->translatableColumns())
            ->mapWithKeys(fn (string $column): array => [
                $column => $this->translated($column, $locale),
            ])
            ->all();
    }

    public function translationSourceHash(string $column): string
    {
        return hash('sha256', (string) ($this->getAttribute($column) ?? ''));
    }

    /**
     * @return list<string>
     */
    public function translationTargetLocales(): array
    {
        if ($this->usesPerColumnSourceLocale()) {
            return array_values((array) config('maison.locales'));
        }

        return collect(config('maison.locales'))
            ->reject(fn (string $locale): bool => $locale === config('maison.default_locale'))
            ->values()
            ->all();
    }

    public function translationUsesAutoDetect(): bool
    {
        return false;
    }

    /**
     * When true, every translatable column remembers the language it was
     * written in (`source_locales` JSON column) and is translated into the
     * other languages. When false the default locale is always the source.
     */
    public function usesPerColumnSourceLocale(): bool
    {
        return false;
    }

    /**
     * The language the given column was written in. Anything not recorded
     * (including every row that predates `source_locales`) is the default locale.
     */
    public function translationSourceLocale(string $column): string
    {
        $default = (string) config('maison.default_locale');

        if (! $this->usesPerColumnSourceLocale()) {
            return $default;
        }

        $recorded = ((array) ($this->getAttribute('source_locales') ?? []))[$column] ?? null;

        return is_string($recorded) && in_array($recorded, (array) config('maison.locales'), true)
            ? $recorded
            : $default;
    }

    /**
     * Source-language map for a brand-new record written in $locale, or null
     * when that is the default locale (the implicit source).
     *
     * @return array<string, string>|null
     */
    public static function sourceLocalesFor(string $locale): ?array
    {
        if ($locale === (string) config('maison.default_locale')) {
            return null;
        }

        return collect((new static)->translatableColumns())
            ->mapWithKeys(fn (string $column): array => [$column => $locale])
            ->all();
    }

    /**
     * Turns text edited while viewing $locale into the attributes to save.
     *
     * Only columns whose submitted text differs from what $locale currently
     * shows are returned. Such a column is now written in $locale: the new text
     * becomes the stored source and the other languages are translated from it
     * by the normal save hooks. The previous source text is kept as a row for
     * its own language until that translation is refreshed, and hand-edited
     * (locked) translations in other languages are left alone.
     *
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function sourceAttributesForEdit(array $columns, array $values, string $locale): array
    {
        $attributes = [];
        $sourceLocales = (array) ($this->getAttribute('source_locales') ?? []);

        foreach ($columns as $column) {
            if (! array_key_exists($column, $values)) {
                continue;
            }

            $new = trim((string) ($values[$column] ?? ''));

            if ($new === trim($this->translated($column, $locale))) {
                continue;
            }

            $previousSource = $this->translationSourceLocale($column);
            $previousText = (string) ($this->getAttribute($column) ?? '');

            if ($previousSource !== $locale && trim($previousText) !== '') {
                $this->translations()->updateOrCreate(
                    ['locale' => $previousSource, 'column' => $column],
                    [
                        'value' => $previousText,
                        'source_hash' => hash('sha256', $previousText),
                        'is_manual' => false,
                    ],
                );
            }

            $this->translations()
                ->where('locale', $locale)
                ->where('column', $column)
                ->delete();

            $this->unsetRelation('translations');

            $attributes[$column] = $new === '' ? null : $new;

            if ($locale === (string) config('maison.default_locale')) {
                unset($sourceLocales[$column]);
            } else {
                $sourceLocales[$column] = $locale;
            }
        }

        if ($attributes !== []) {
            $attributes['source_locales'] = $sourceLocales === [] ? null : $sourceLocales;
        }

        return $attributes;
    }

    public function translationUsesHtml(): bool
    {
        return false;
    }

    /**
     * When true, saving the model only re-translates the source columns that
     * actually changed instead of every column that has no matching row.
     */
    public function translatesOnlyChangedColumns(): bool
    {
        return false;
    }

    /**
     * Columns holding `## ` subheadings and paragraphs. They are translated
     * block by block so the heading markers never pass through DeepL.
     *
     * @return list<string>
     */
    public function translationMarkdownColumns(): array
    {
        return [];
    }

    /**
     * @param  list<string>|null  $onlyLocales
     * @param  list<string>|null  $onlyColumns  Limit the run to these source columns.
     * @param  bool  $force  Overwrite existing rows, including hand-edited ones.
     */
    public function dispatchDeepLTranslation(?array $onlyLocales = null, ?array $onlyColumns = null, bool $force = false): void
    {
        if ($this->translatableColumns() === [] || ! $this->exists) {
            return;
        }

        TranslateModelJob::dispatch($this::class, (int) $this->getKey(), $onlyLocales, $onlyColumns, $force);
    }

    public function translationSourceIsDirty(): bool
    {
        return $this->changedTranslatableColumns() !== [];
    }

    /**
     * @return list<string>
     */
    public function changedTranslatableColumns(): array
    {
        return collect($this->translatableColumns())
            ->filter(fn (string $column): bool => $this->wasChanged($column))
            ->values()
            ->all();
    }

    private function isDeniedTranslationColumn(string $name): bool
    {
        if (in_array($name, self::TRANSLATION_DENY_EXACT, true)) {
            return true;
        }

        if (str_ends_with($name, '_id') || str_ends_with($name, '_at') || str_ends_with($name, '_url')) {
            return true;
        }

        if (Str::startsWith($name, 'stripe_')) {
            return true;
        }

        return Str::contains($name, ['token', 'password', 'hash', 'secret']);
    }
}
