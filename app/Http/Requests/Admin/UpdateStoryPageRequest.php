<?php

namespace App\Http\Requests\Admin;

use App\Enums\HomeHeroMediaType;
use App\Models\StoryPage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStoryPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $flags = [];

        foreach (StoryPage::VISIBLE_COLUMNS as $column) {
            $flags[$column] = $this->boolean($column);
        }

        foreach (array_keys(StoryPage::IMAGE_SLOTS) as $slot) {
            $flags["{$slot}_remove_image"] = $this->boolean("{$slot}_remove_image");
        }

        $this->merge($flags);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'hero_media_type' => ['sometimes', Rule::enum(HomeHeroMediaType::class)],
        ];

        foreach (StoryPage::VISIBLE_COLUMNS as $column) {
            $rules[$column] = ['required', 'boolean'];
        }

        foreach ([...StoryPage::UNTRANSLATED_COLUMNS, ...StoryPage::TRANSLATION_COLUMNS] as $column) {
            $rules[$column] = ['required', 'string', 'max:'.StoryPage::maxLength($column)];
        }

        foreach (array_keys(StoryPage::IMAGE_SLOTS) as $slot) {
            $rules["{$slot}_image"] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'];
            $rules["{$slot}_remove_image"] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (
                    $this->input('hero_media_type') === HomeHeroMediaType::Video->value
                    && ! StoryPage::current()->heroMedia()->hasPlayableVideo()
                ) {
                    $validator->errors()->add(
                        'hero_media_type',
                        __('Upload a desktop MP4 video and a desktop poster before switching to video.'),
                    );
                }
            },
        ];
    }
}
