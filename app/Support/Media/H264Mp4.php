<?php

namespace App\Support\Media;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * An uploaded MP4 whose picture track is H.264.
 */
final class H264Mp4 implements ValidationRule
{
    private const H264_CODECS = ['avc1', 'avc3'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $report = $value instanceof UploadedFile ? Mp4Inspector::inspect((string) $value->getRealPath()) : null;

        if (
            $report === null
            || $report['videoCodecs'] === []
            || array_diff($report['videoCodecs'], self::H264_CODECS) !== []
        ) {
            $fail(__('This video is not an H.264 MP4. Export it as MP4 (H.264) and upload it again.'));
        }
    }
}
