<?php

namespace App\Jobs;

use App\Models\Concerns\TranslatesWithDeepL;
use App\Services\Translation\DeepLTranslator;
use App\Support\Html\LegalHtml;
use App\Support\LongDescription;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;

class TranslateModelJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 60, 120, 300];

    /**
     * Limit the run to these source columns. Declared with a property default
     * (not promoted) so jobs already queued before this field existed still
     * unserialize cleanly.
     *
     * @var list<string>|null
     */
    public ?array $onlyColumns = null;

    /**
     * Overwrite existing rows, including hand-edited ones. Property default for
     * the same reason as $onlyColumns.
     */
    public bool $force = false;

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<string>|null  $onlyLocales
     * @param  list<string>|null  $onlyColumns
     */
    public function __construct(
        public string $modelClass,
        public int $modelId,
        public ?array $onlyLocales = null,
        ?array $onlyColumns = null,
        bool $force = false,
    ) {
        $this->onlyColumns = $onlyColumns;
        $this->force = $force;
    }

    public function uniqueId(): string
    {
        $localeKey = $this->onlyLocales === null
            ? 'all'
            : implode(',', $this->onlyLocales);

        $key = $this->modelClass.':'.$this->modelId.':'.$localeKey;

        if ($this->onlyColumns !== null) {
            $key .= ':columns='.implode(',', $this->onlyColumns);
        }

        return $this->force ? $key.':force' : $key;
    }

    public function handle(DeepLTranslator $translator): void
    {
        try {
            $modelClassIsValid = class_exists($this->modelClass)
                && is_subclass_of($this->modelClass, Model::class);
        } catch (\Throwable) {
            $modelClassIsValid = false;
        }

        if (! $modelClassIsValid) {
            Log::warning('TranslateModelJob skipped missing or invalid model class.', [
                'model_class' => $this->modelClass,
                'model_id' => $this->modelId,
            ]);

            return;
        }

        $model = $this->modelClass::query()->find($this->modelId);

        if ($model === null || ! in_array(TranslatesWithDeepL::class, class_uses_recursive($model), true)) {
            return;
        }

        /** @var Model&object{translatableColumns: callable, translations: mixed, translationTargetLocales: callable, translationUsesAutoDetect: callable, translationUsesHtml: callable, translationMarkdownColumns: callable, usesPerColumnSourceLocale: callable, translationSourceLocale: callable, translationSourceHash: callable} $model */
        $columns = $model->translatableColumns();
        $targets = collect($model->translationTargetLocales());
        $usesHtml = $model->translationUsesHtml();
        $markdownColumns = $usesHtml ? [] : $model->translationMarkdownColumns();

        if ($this->onlyColumns !== null) {
            $columns = array_values(array_intersect($columns, $this->onlyColumns));
        }

        if ($this->onlyLocales !== null) {
            $targets = $targets->intersect($this->onlyLocales)->values();
        }

        if ($columns === [] || $targets->isEmpty()) {
            return;
        }

        $perColumnSources = $model->usesPerColumnSourceLocale();
        $autoDetect = $model->translationUsesAutoDetect();

        $model->loadMissing('translations');

        foreach ($targets as $locale) {
            /** @var array<string, array<string, string>> $pendingBySource */
            $pendingBySource = [];

            foreach ($columns as $column) {
                $columnSource = $model->translationSourceLocale($column);

                // A column is never translated into the language it was written in.
                if ($perColumnSources && $columnSource === $locale) {
                    continue;
                }

                $source = trim((string) ($model->getAttribute($column) ?? ''));

                if ($source === '') {
                    continue;
                }

                if ($usesHtml) {
                    $source = LegalHtml::sanitize($source);

                    if (LegalHtml::isBlank($source)) {
                        continue;
                    }
                }

                $hash = $model->translationSourceHash($column);
                $existing = $model->translations->first(
                    fn ($translation): bool => $translation->locale === $locale
                        && $translation->column === $column,
                );

                if (! $this->force && $existing !== null) {
                    // Hand-edited rows are never overwritten by an automatic run.
                    if ($existing->is_manual || $existing->source_hash === $hash) {
                        continue;
                    }
                }

                $pendingBySource[$autoDetect ? '' : $columnSource][$column] = $source;
            }

            foreach ($pendingBySource as $sourceKey => $pending) {
                if (! $translator->configured()) {
                    return;
                }

                $sourceLang = $sourceKey === '' ? null : strtoupper((string) $sourceKey);

                if (! $this->translateGroup($translator, $model, $locale, $sourceLang, $pending, $usesHtml, $markdownColumns)) {
                    return;
                }
            }

            $model->unsetRelation('translations');
            $model->load('translations');
        }
    }

    /**
     * Translates one group of columns that share a source language into one
     * target locale and stores the rows. Returns false when the run must stop
     * (DeepL quota exhausted, job released for later).
     *
     * @param  array<string, string>  $pending  column => source text
     * @param  list<string>  $markdownColumns
     */
    private function translateGroup(
        DeepLTranslator $translator,
        Model $model,
        string $locale,
        ?string $sourceLang,
        array $pending,
        bool $usesHtml,
        array $markdownColumns,
    ): bool {
        /** @var list<string> $batch */
        $batch = [];
        /** @var array<string, array{index?: int, blocks?: list<array{type: 'heading'|'paragraph', text: string}>, indexes?: list<int>}> $plan */
        $plan = [];

        foreach ($pending as $column => $source) {
            if (in_array($column, $markdownColumns, true)) {
                $blocks = LongDescription::blocks($source);

                if ($blocks === []) {
                    continue;
                }

                $indexes = [];

                foreach ($blocks as $block) {
                    $indexes[] = count($batch);
                    $batch[] = $block['text'];
                }

                $plan[$column] = ['blocks' => $blocks, 'indexes' => $indexes];

                continue;
            }

            $plan[$column] = ['index' => count($batch)];
            $batch[] = $source;
        }

        if ($batch === []) {
            return true;
        }

        try {
            $translated = $translator->translateMany(
                $batch,
                $translator->targetLang($locale),
                $sourceLang,
                $usesHtml,
            );
        } catch (RequestException $exception) {
            if ($exception->response?->status() === 456) {
                $this->release(3600);

                return false;
            }

            throw $exception;
        }

        foreach ($plan as $column => $entry) {
            if (isset($entry['blocks'], $entry['indexes'])) {
                $value = LongDescription::join(
                    collect($entry['blocks'])
                        ->map(fn (array $block, int $position): array => [
                            'type' => $block['type'],
                            'text' => (string) ($translated[$entry['indexes'][$position]] ?? $block['text']),
                        ])
                        ->all(),
                );
            } else {
                $value = $translated[$entry['index']] ?? $pending[$column];
            }

            if ($usesHtml) {
                $value = LegalHtml::sanitize($value);
            }

            $model->translations()->updateOrCreate(
                [
                    'locale' => $locale,
                    'column' => $column,
                ],
                [
                    'value' => $value,
                    'source_hash' => $model->translationSourceHash($column),
                    'is_manual' => false,
                ],
            );
        }

        if (method_exists($model, 'translationsWritten')) {
            $model->translationsWritten($locale, array_keys($plan));
        }

        return true;
    }
}
