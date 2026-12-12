<?php

namespace App\Http\Requests\Admin;

use App\Models\BagContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBagContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = ['contents' => ['required', 'array']];

        foreach (BagContent::LOCALES as $locale) {
            $rules["contents.{$locale}"] = ['required', 'array'];

            foreach (array_keys(BagContent::FIELDS) as $field) {
                $rules["contents.{$locale}.{$field}"] = ['nullable', 'string', 'max:255'];
            }
        }

        return $rules;
    }
}
