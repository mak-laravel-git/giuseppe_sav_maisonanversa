<?php

namespace App\Support\Media;

use App\Enums\HomeHeroMediaSlot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The video and thumbnail files of a hero, shared by the homepage and the story
 * page. The columns are the slot columns, with the record's own prefix.
 */
class HeroMedia
{
    public function __construct(
        private readonly Model $record,
        private readonly string $directory,
        private readonly string $columnPrefix = '',
    ) {}

    public function column(HomeHeroMediaSlot $slot): string
    {
        return $this->columnPrefix.$slot->column();
    }

    public function url(HomeHeroMediaSlot $slot): ?string
    {
        $path = $this->record->getAttribute($this->column($slot));

        return filled($path) ? Storage::disk('public')->url($path) : null;
    }

    /**
     * @return array<string, string|null> Keyed by slot name.
     */
    public function urls(): array
    {
        $urls = [];

        foreach (HomeHeroMediaSlot::cases() as $slot) {
            $urls[$slot->value] = $this->url($slot);
        }

        return $urls;
    }

    /**
     * A video needs at least the desktop MP4 and its thumbnail.
     */
    public function hasPlayableVideo(): bool
    {
        return $this->url(HomeHeroMediaSlot::DesktopMp4) !== null
            && $this->url(HomeHeroMediaSlot::DesktopPoster) !== null;
    }

    /**
     * What the storefront player needs, or null while the video is incomplete.
     * A screen size without its own file borrows the desktop one.
     *
     * @return array{
     *     desktop: array{mp4: string, webm: string|null, poster: string},
     *     mobile: array{mp4: string, webm: string|null, poster: string}
     * }|null
     */
    public function sources(): ?array
    {
        if (! $this->hasPlayableVideo()) {
            return null;
        }

        $desktop = [
            'mp4' => (string) $this->url(HomeHeroMediaSlot::DesktopMp4),
            'webm' => $this->url(HomeHeroMediaSlot::DesktopWebm),
            'poster' => (string) $this->url(HomeHeroMediaSlot::DesktopPoster),
        ];

        $mobileMp4 = $this->url(HomeHeroMediaSlot::MobileMp4);
        $mobile = $mobileMp4 === null
            ? $desktop
            : [...$desktop, 'mp4' => $mobileMp4, 'webm' => $this->url(HomeHeroMediaSlot::MobileWebm)];

        return [
            'desktop' => $desktop,
            'mobile' => [
                ...$mobile,
                'poster' => $this->url(HomeHeroMediaSlot::MobilePoster) ?? $desktop['poster'],
            ],
        ];
    }

    /**
     * Saves one uploaded file and returns the toast that tells the result.
     *
     * @return array{type: string, message: string}
     */
    public function store(HomeHeroMediaSlot $slot, UploadedFile $file): array
    {
        $needsFastStart = $slot->isMp4()
            && Mp4Inspector::inspect((string) $file->getRealPath())['fastStart'] === false;

        $path = $file->storeAs($this->directory, Str::random(40).'.'.$this->extension($slot, $file), 'public');

        if ($path === false) {
            throw ValidationException::withMessages(['file' => __('The file could not be saved.')]);
        }

        $previous = $this->record->getAttribute($this->column($slot));
        $changes = [$this->column($slot) => $path];
        $obsolete = [$previous];

        // Browsers prefer the WebM, so a replaced MP4 would keep showing the old video.
        $webm = $slot->webmCompanion();

        if ($webm !== null && $previous !== null && $this->record->getAttribute($this->column($webm)) !== null) {
            $obsolete[] = $this->record->getAttribute($this->column($webm));
            $changes[$this->column($webm)] = null;
        }

        $this->record->update($changes);
        Storage::disk('public')->delete(array_values(array_filter($obsolete)));

        return match (true) {
            $needsFastStart => [
                'type' => 'warning',
                'message' => __('Video saved, but it starts slowly. Export it with fast start (web optimised) and upload it again.'),
            ],
            count($changes) > 1 => [
                'type' => 'warning',
                'message' => __('Video saved. The old WebM was removed; upload a new one if you want it.'),
            ],
            default => ['type' => 'success', 'message' => __('File saved.')],
        };
    }

    /**
     * @param  bool  $videoIsLive  Whether visitors currently see the video.
     */
    public function remove(HomeHeroMediaSlot $slot, bool $videoIsLive): void
    {
        if ($videoIsLive && $slot->isRequiredForVideo()) {
            throw ValidationException::withMessages([
                'file' => __('Switch the background to image before removing this file.'),
            ]);
        }

        $path = $this->record->getAttribute($this->column($slot));

        if ($path !== null) {
            $this->record->update([$this->column($slot) => null]);
            Storage::disk('public')->delete($path);
        }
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
