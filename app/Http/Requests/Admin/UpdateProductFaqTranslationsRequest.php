<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesTranslationTarget;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductFaqTranslationsRequest extends FormRequest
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
            "{$target}.question" => ['required', 'string', 'max:5000'],
            "{$target}.answer" => ['required', 'string', 'max:20000'],
        ];
    }
}
