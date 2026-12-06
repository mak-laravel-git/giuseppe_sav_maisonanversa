<?php

namespace App\Http\Requests\Admin;

use App\Models\ContactPageContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateContactPageRequest extends FormRequest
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

        foreach (ContactPageContent::LOCALES as $locale) {
            $rules["contents.{$locale}"] = ['required', 'array'];
            $rules["contents.{$locale}.greeting_morning"] = ['nullable', 'string', 'max:255'];
            $rules["contents.{$locale}.greeting_afternoon"] = ['nullable', 'string', 'max:255'];
            $rules["contents.{$locale}.greeting_evening"] = ['nullable', 'string', 'max:255'];
            $rules["contents.{$locale}.bubble_text"] = ['nullable', 'string', 'max:1000'];
            $rules["contents.{$locale}.direct_rows"] = ['nullable', 'array', 'max:8'];
            $rules["contents.{$locale}.direct_rows.*.label"] = ['nullable', 'string', 'max:80'];
            $rules["contents.{$locale}.direct_rows.*.value"] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }
}
