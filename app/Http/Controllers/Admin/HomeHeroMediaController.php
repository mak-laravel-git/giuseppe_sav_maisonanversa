<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HomeHeroMediaSlot;
use App\Enums\HomeHeroMediaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadHomeHeroMediaRequest;
use App\Models\HomeHero;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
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

        Inertia::flash('toast', HomeHero::current()->heroMedia()->store($slot, $file));

        return back();
    }

    public function destroy(string $locale, HomeHeroMediaSlot $slot): RedirectResponse
    {
        $hero = HomeHero::current();

        $hero->heroMedia()->remove($slot, $hero->media_type === HomeHeroMediaType::Video);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('File removed.')]);

        return back();
    }
}
