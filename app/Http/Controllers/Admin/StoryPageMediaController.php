<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HomeHeroMediaSlot;
use App\Enums\HomeHeroMediaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadHomeHeroMediaRequest;
use App\Models\StoryPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;

/**
 * The video and thumbnail files of the story hero. Each file is saved on its
 * own so a large upload never holds the story form hostage.
 */
class StoryPageMediaController extends Controller
{
    public function store(
        UploadHomeHeroMediaRequest $request,
        string $locale,
        HomeHeroMediaSlot $slot,
    ): RedirectResponse {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        Inertia::flash('toast', StoryPage::current()->heroMedia()->store($slot, $file));

        return back();
    }

    public function destroy(string $locale, HomeHeroMediaSlot $slot): RedirectResponse
    {
        $page = StoryPage::current();

        $page->heroMedia()->remove($slot, $page->hero_media_type === HomeHeroMediaType::Video);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('File removed.')]);

        return back();
    }
}
