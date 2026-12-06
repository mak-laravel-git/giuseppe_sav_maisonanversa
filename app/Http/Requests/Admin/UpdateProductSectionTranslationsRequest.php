<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesTranslationTarget;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductSectionTranslationsRequest extends FormRequest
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
            $target => ['required', 'array'],
            "{$target}.sections" => ['nullable', 'array'],
            "{$target}.sections.*.eyebrow" => ['nullable', 'string', 'max:255'],
            "{$target}.sections.*.heading" => ['nullable', 'string', 'max:255'],
            "{$target}.sections.*.subheading" => ['nullable', 'string', 'max:255'],
            "{$target}.sections.*.intro" => ['nullable', 'string', 'max:120'],
            "{$target}.sections.*.items" => ['nullable', 'array'],
            "{$target}.sections.*.items.*.title" => ['nullable', 'string', 'max:255'],
            "{$target}.sections.*.items.*.body" => ['nullable', 'string', 'max:5000'],
        ];
    }
}
