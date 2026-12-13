<?php

namespace App\Http\Requests\Admin;

use App\Models\HomeContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHomeContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $visibility = [];

        foreach (HomeContent::VISIBLE_COLUMNS as $column) {
            $visibility[$column] = $this->boolean($column);
        }

        $removes = [];

        foreach (array_keys(HomeContent::IMAGE_SLOTS) as $slot) {
            $removes["{$slot}_remove_image"] = $this->boolean("{$slot}_remove_image");
        }

        $this->merge([
            ...$visibility,
            ...$removes,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'contents' => ['required', 'array'],
            'shared' => ['required', 'array'],
        ];

        foreach (HomeContent::VISIBLE_COLUMNS as $column) {
            $rules[$column] = ['required', 'boolean'];
        }

        foreach (HomeContent::UNTRANSLATED_COLUMNS as $column) {
            $rules["shared.{$column}"] = [
                'required',
                'string',
                'max:'.HomeContent::maxLength($column),
            ];
        }

        foreach (array_keys(HomeContent::IMAGE_SLOTS) as $slot) {
            $rules["{$slot}_image"] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'];
            $rules["{$slot}_remove_image"] = ['sometimes', 'boolean'];
        }

        foreach (array_values(config('maison.locales')) as $locale) {
            $rules["contents.{$locale}"] = ['required', 'array'];

            foreach (HomeContent::LOCALIZED_COLUMNS as $column) {
                $rules["contents.{$locale}.{$column}"] = [
                    'required',
                    'string',
                    'max:'.HomeContent::maxLength($column),
                ];
            }
        }

        return $rules;
    }
}
