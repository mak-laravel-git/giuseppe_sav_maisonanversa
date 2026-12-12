<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HomeHeroAction;
use App\Enums\HomeHeroMediaSlot;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateHomeHeroRequest;
use App\Models\HomeHero;
use App\Support\HomeHeroPresenter;
use App\Support\Imagery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class HomeHeroController extends Controller
{
    public function edit(Request $request, string $locale, HomeHeroPresenter $presenter): Response
    {
        $hero = HomeHero::current()->load('translations');

        return Inertia::render('admin/home-hero/edit', [
            'hero' => $this->formPayload($hero, $presenter),
            'contents' => $this->contentsBundle($hero, $presenter),
            'actions' => $this->actionOptions(),
            'pages' => $this->pageOptions(),
            'fallbackImageUrl' => Imagery::assetUrl('hero-mansion'),
            'locales' => array_values(config('maison.locales')),
        ]);
    }

    public function update(UpdateHomeHeroRequest $request, string $locale): RedirectResponse
    {
        $hero = HomeHero::current();
        $validated = $request->validated();
        $contents = $validated['contents'];
        $sourceLocale = (string) config('maison.default_locale');

        $data = $request->safe()->except(['image', 'remove_image', 'contents']);

        foreach (HomeHero::SLOTS as $slot) {
            $action = HomeHeroAction::from((string) $data["{$slot}_action"]);

            if (! $action->needsTarget()) {
                $data["{$slot}_target"] = null;
            }
        }

        foreach (HomeHero::LOCALIZED_COLUMNS as $column) {
            $data[$column] = (string) ($contents[$sourceLocale][$column] ?? '');
        }

        if ($request->hasFile('image')) {
            $this->deleteImage($hero);
            $data['image_path'] = $this->storeImage($request->file('image'));
        } elseif ($request->boolean('remove_image')) {
            $this->deleteImage($hero);
            $data['image_path'] = null;
        }

        $hero->updateWithoutTranslating($data);
        $hero->refresh();

        foreach ($this->translationLocales() as $targetLocale) {
            if ($targetLocale === $sourceLocale) {
                continue;
            }

            foreach (HomeHero::LOCALIZED_COLUMNS as $column) {
                $hero->translations()->updateOrCreate(
                    [
                        'locale' => $targetLocale,
                        'column' => $column,
                    ],
                    [
                        'value' => (string) ($contents[$targetLocale][$column] ?? ''),
                        'source_hash' => $hero->translationSourceHash($column),
                        'is_manual' => true,
                    ],
                );
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Home hero saved.')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function formPayload(HomeHero $hero, HomeHeroPresenter $presenter): array
    {
        $payload = [
            'image_url' => $presenter->imageUrl($hero),
            'media_type' => $hero->media_type->value,
            'media' => $this->mediaUrls($hero, $presenter),
            'show_counter' => $hero->show_counter,
            'title' => (string) $hero->title,
            'title_accent' => (string) $hero->title_accent,
            'tagline' => (string) $hero->tagline,
        ];

        foreach (HomeHero::SLOTS as $slot) {
            $action = $hero->{$slot.'_action'};
            $payload["{$slot}_action"] = $action instanceof HomeHeroAction ? $action->value : (string) $action;
            $payload["{$slot}_target"] = (string) ($hero->{$slot.'_target'} ?? '');
        }

        return $payload;
    }

    /**
     * Per-locale form values. NL uses the model columns. EN/FR use their
     * translation rows when present; otherwise a dictionary suggestion so the
     * three tabs are not identical Dutch.
     *
     * @return array<string, array<string, string>>
     */
    private function contentsBundle(HomeHero $hero, HomeHeroPresenter $presenter): array
    {
        $bundle = [];
        $sourceLocale = (string) config('maison.default_locale');

        $hero->loadMissing('translations');

        foreach ($this->translationLocales() as $targetLocale) {
            $bundle[$targetLocale] = [];

            foreach (HomeHero::LOCALIZED_COLUMNS as $column) {
                $source = (string) ($hero->getAttribute($column) ?? '');

                if ($targetLocale === $sourceLocale) {
                    $bundle[$targetLocale][$column] = $source;

                    continue;
                }

                $row = $hero->translations->first(
                    fn ($translation): bool => $translation->locale === $targetLocale
                        && $translation->column === $column,
                );

                if (filled($row?->value)) {
                    $bundle[$targetLocale][$column] = (string) $row->value;

                    continue;
                }

                $bundle[$targetLocale][$column] = $presenter->localizeCopy($source, $targetLocale);
            }
        }

        return $bundle;
    }

    /**
     * @return array<string, string|null>
     */
    private function mediaUrls(HomeHero $hero, HomeHeroPresenter $presenter): array
    {
        $urls = [];

        foreach (HomeHeroMediaSlot::cases() as $slot) {
            $urls[$slot->value] = $presenter->mediaUrl($hero->getAttribute($slot->column()));
        }

        return $urls;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function actionOptions(): array
    {
        return array_map(
            fn (HomeHeroAction $action): array => [
                'value' => $action->value,
                'label' => $action->label(),
            ],
            HomeHeroAction::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function pageOptions(): array
    {
        $pages = [];

        foreach (HomeHeroPresenter::PAGE_LABELS as $value => $label) {
            $pages[] = [
                'value' => $value,
                'label' => $label,
            ];
        }

        return $pages;
    }

    /**
     * @return list<string>
     */
    private function translationLocales(): array
    {
        return array_values(config('maison.locales'));
    }

    private function storeImage(UploadedFile $file): string
    {
        return $file->store('home-heroes', 'public');
    }

    private function deleteImage(HomeHero $hero): void
    {
        if ($hero->image_path === null || $hero->image_path === '') {
            return;
        }

        Storage::disk('public')->delete($hero->image_path);
    }
}
