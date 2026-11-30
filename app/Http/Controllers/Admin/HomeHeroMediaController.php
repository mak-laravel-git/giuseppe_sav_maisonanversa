<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HomeHeroMediaSlot;
use App\Enums\HomeHeroMediaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadHomeHeroMediaRequest;
use App\Models\HomeHero;
use App\Support\Media\Mp4Inspector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The video and poster files of the hero background. Each file is saved on its
 * own so a large upload never holds the hero copy form hostage.
 */
class HomeHeroMediaController extends Controller
{
    public function store(
        UploadHomeHeroMediaRequest $request,
        string $locale,
        HomeHeroMediaSlot $slot,
    ): RedirectResponse {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $needsFastStart = $slot->isMp4()
            && Mp4Inspector::inspect((string) $file->getRealPath())['fastStart'] === false;

        $path = $file->storeAs('home-heroes', Str::random(40).'.'.$this->extension($slot, $file), 'public');

        if ($path === false) {
            throw ValidationException::withMessages(['file' => __('The file could not be saved.')]);
        }

        $hero = HomeHero::current();
        $previous = $hero->getAttribute($slot->column());
        $changes = [$slot->column() => $path];
        $obsolete = [$previous];

        // Browsers prefer the WebM, so a replaced MP4 would keep showing the old video.
        $webm = $slot->webmCompanion();

        if ($webm !== null && $previous !== null && $hero->getAttribute($webm->column()) !== null) {
            $obsolete[] = $hero->getAttribute($webm->column());
            $changes[$webm->column()] = null;
        }

        $hero->update($changes);
        Storage::disk('public')->delete(array_values(array_filter($obsolete)));

        Inertia::flash('toast', match (true) {
            $needsFastStart => [
                'type' => 'warning',
                'message' => __('Video saved, but it starts slowly. Export it with fast start (web optimised) and upload it again.'),
            ],
            count($changes) > 1 => [
                'type' => 'warning',
                'message' => __('Video saved. The old WebM was removed; upload a new one if you want it.'),
            ],
            default => ['type' => 'success', 'message' => __('File saved.')],
        });

        return back();
    }

    public function destroy(string $locale, HomeHeroMediaSlot $slot): RedirectResponse
    {
        $hero = HomeHero::current();

        if ($hero->media_type === HomeHeroMediaType::Video && $slot->isRequiredForVideo()) {
            throw ValidationException::withMessages([
                'file' => __('Switch the background to image before removing this file.'),
            ]);
        }

        $path = $hero->getAttribute($slot->column());

        if ($path !== null) {
            $hero->update([$slot->column() => null]);
            Storage::disk('public')->delete($path);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('File removed.')]);

        return back();
    }

    /**
     * The web server picks the content type from the extension, so it never
     * comes from the guessed MIME type of a video.
     */
    private function extension(HomeHeroMediaSlot $slot, UploadedFile $file): string
    {
        return match (true) {
            $slot->isMp4() => 'mp4',
            $slot->isWebm() => 'webm',
            default => $file->extension(),
        };
    }
}
