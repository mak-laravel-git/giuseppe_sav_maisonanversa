<?php

namespace App\Http\Requests\Admin;

use App\Enums\HomeHeroAction;
use App\Enums\HomeHeroMediaType;
use App\Models\HomeHero;
use App\Support\HomeHeroPresenter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHomeHeroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'show_counter' => $this->boolean('show_counter'),
            'remove_image' => $this->boolean('remove_image'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'remove_image' => ['sometimes', 'boolean'],
            'media_type' => ['sometimes', Rule::enum(HomeHeroMediaType::class)],
            'title' => ['required', 'string', 'max:80'],
            'title_accent' => ['required', 'string', 'max:80'],
            'tagline' => ['required', 'string', 'max:255'],
            'show_counter' => ['required', 'boolean'],
            'contents' => ['required', 'array'],
        ];

        foreach (array_values(config('maison.locales')) as $locale) {
            $rules["contents.{$locale}"] = ['required', 'array'];

            $rules["contents.{$locale}.eyebrow"] = ['nullable', 'string', 'max:160'];
            $rules["contents.{$locale}.counter_line_one"] = ['nullable', 'string', 'max:80'];
            $rules["contents.{$locale}.counter_line_two"] = ['nullable', 'string', 'max:80'];
            $rules["contents.{$locale}.primary_label"] = ['nullable', 'string', 'max:80'];
            $rules["contents.{$locale}.secondary_label"] = ['nullable', 'string', 'max:80'];
            $rules["contents.{$locale}.tertiary_label"] = ['nullable', 'string', 'max:80'];
        }

        foreach (HomeHero::SLOTS as $slot) {
            $rules["{$slot}_action"] = ['required', Rule::enum(HomeHeroAction::class)];
            $rules["{$slot}_target"] = ['nullable', 'string', 'max:500'];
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
                    $this->input('media_type') === HomeHeroMediaType::Video->value
                    && ! HomeHero::current()->hasPlayableVideo()
                ) {
                    $validator->errors()->add(
                        'media_type',
                        __('Upload a desktop MP4 video and a desktop poster before switching to video.'),
                    );
                }
            },
            function (Validator $validator): void {
                foreach (HomeHero::SLOTS as $slot) {
                    $action = HomeHeroAction::tryFrom((string) $this->input("{$slot}_action"));

                    if ($action === null) {
                        continue;
                    }

                    $target = trim((string) $this->input("{$slot}_target", ''));

                    if ($action !== HomeHeroAction::Hidden) {
                        foreach (array_values(config('maison.locales')) as $locale) {
                            $label = trim((string) data_get($this->input('contents'), "{$locale}.{$slot}_label", ''));

                            if ($label === '') {
                                $validator->errors()->add(
                                    "contents.{$locale}.{$slot}_label",
                                    __('A visible button needs a label.'),
                                );
                            }
                        }
                    }

                    if ($action === HomeHeroAction::MaisonPage && ! array_key_exists($target, HomeHeroPresenter::PAGES)) {
                        $validator->errors()->add(
                            "{$slot}_target",
                            __('Choose a Maison page.'),
                        );
                    }

                    if ($action === HomeHeroAction::External && ! $this->isHttpsUrl($target)) {
                        $validator->errors()->add(
                            "{$slot}_target",
                            __('An external button requires an https address.'),
                        );
                    }
                }

                foreach (array_values(config('maison.locales')) as $locale) {
                    foreach (['eyebrow', 'counter_line_one', 'counter_line_two'] as $column) {
                        $value = trim((string) data_get($this->input('contents'), "{$locale}.{$column}", ''));

                        if ($value === '') {
                            $validator->errors()->add(
                                "contents.{$locale}.{$column}",
                                __('This field is required.'),
                            );
                        }
                    }
                }
            },
        ];
    }

    private function isHttpsUrl(string $target): bool
    {
        return str_starts_with($target, 'https://')
            && filter_var($target, FILTER_VALIDATE_URL) !== false;
    }
}
