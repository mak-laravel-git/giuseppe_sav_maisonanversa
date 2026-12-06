<?php

namespace App\Http\Requests\Admin\Concerns;

use Illuminate\Validation\Rule;

/**
 * Product translation requests act on one language at a time: saving by hand
 * and retranslating (DeepL) both name the language in `target_locale`.
 */
trait ValidatesTranslationTarget
{
    /**
     * Every language a staff member can save or retranslate.
     *
     * @return list<string>
     */
    protected function savableLocales(): array
    {
        return array_values((array) config('maison.locales'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function savableLocaleRules(): array
    {
        return [
            'target_locale' => ['required', 'string', Rule::in($this->savableLocales())],
        ];
    }

    /**
     * The locale submitted in `target_locale` when it is a savable one, else null.
     */
    protected function submittedSavableLocale(): ?string
    {
        $target = $this->input('target_locale');

        return is_string($target) && in_array($target, $this->savableLocales(), true)
            ? $target
            : null;
    }
}
