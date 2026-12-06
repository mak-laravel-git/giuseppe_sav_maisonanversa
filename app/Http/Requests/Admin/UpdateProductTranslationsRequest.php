<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesTranslationTarget;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductTranslationsRequest extends FormRequest
{
    use ValidatesTranslationTarget;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $target = $this->submittedSavableLocale();

        if ($target === null) {
            return $this->savableLocaleRules();
        }

        return [
            ...$this->savableLocaleRules(),
            "{$target}.name" => ['required', 'string', 'max:255'],
            "{$target}.eyebrow" => ['nullable', 'string', 'max:255'],
            "{$target}.hero_eyebrow" => ['nullable', 'string', 'max:255'],
            "{$target}.hero_subtitle" => ['nullable', 'string', 'max:5000'],
            "{$target}.description" => ['nullable', 'string', 'max:20000'],
            "{$target}.long_description" => ['nullable', 'string', 'max:60000'],
            "{$target}.expected_delivery_label" => ['nullable', 'string', 'max:255'],
            "{$target}.meta_title" => ['nullable', 'string', 'max:255'],
            "{$target}.meta_description" => ['nullable', 'string', 'max:5000'],
            "{$target}.meta_keywords" => ['nullable', 'string', 'max:500'],
        ];
    }
}
