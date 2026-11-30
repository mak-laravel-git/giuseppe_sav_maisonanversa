<?php

namespace App\Enums;

/**
 * One uploadable file of the hero video background.
 */
enum HomeHeroMediaSlot: string
{
    case DesktopMp4 = 'desktop_mp4';
    case DesktopWebm = 'desktop_webm';
    case DesktopPoster = 'desktop_poster';
    case MobileMp4 = 'mobile_mp4';
    case MobileWebm = 'mobile_webm';
    case MobilePoster = 'mobile_poster';

    /**
     * The home_heroes column that stores this file.
     */
    public function column(): string
    {
        return match ($this) {
            self::DesktopMp4 => 'video_desktop_mp4_path',
            self::DesktopWebm => 'video_desktop_webm_path',
            self::DesktopPoster => 'poster_desktop_path',
            self::MobileMp4 => 'video_mobile_mp4_path',
            self::MobileWebm => 'video_mobile_webm_path',
            self::MobilePoster => 'poster_mobile_path',
        };
    }

    public function isMp4(): bool
    {
        return $this === self::DesktopMp4 || $this === self::MobileMp4;
    }

    public function isWebm(): bool
    {
        return $this === self::DesktopWebm || $this === self::MobileWebm;
    }

    /**
     * The video background cannot be switched on without these files.
     */
    public function isRequiredForVideo(): bool
    {
        return $this === self::DesktopMp4 || $this === self::DesktopPoster;
    }

    /**
     * The WebM that belongs to the same screen size as an MP4 slot.
     */
    public function webmCompanion(): ?self
    {
        return match ($this) {
            self::DesktopMp4 => self::DesktopWebm,
            self::MobileMp4 => self::MobileWebm,
            default => null,
        };
    }
}
