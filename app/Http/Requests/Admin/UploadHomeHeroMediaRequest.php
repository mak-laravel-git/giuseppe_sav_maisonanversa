<?php

namespace App\Http\Requests\Admin;

use App\Enums\HomeHeroMediaSlot;
use App\Support\Media\H264Mp4;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadHomeHeroMediaRequest extends FormRequest
{
    private const MAX_VIDEO_KILOBYTES = 30720;

    private const MAX_POSTER_KILOBYTES = 8192;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var HomeHeroMediaSlot $slot */
        $slot = $this->route('slot');

        $file = match (true) {
            $slot->isMp4() => [
                'extensions:mp4',
                // Detection differs per MP4 brand; H264Mp4 checks the content itself.
                'mimetypes:video/mp4,video/x-m4v,application/mp4',
                'max:'.self::MAX_VIDEO_KILOBYTES,
                new H264Mp4,
            ],
            $slot->isWebm() => [
                'extensions:webm',
                'mimetypes:video/webm',
                'max:'.self::MAX_VIDEO_KILOBYTES,
            ],
            default => [
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.self::MAX_POSTER_KILOBYTES,
            ],
        };

        return [
            'file' => ['bail', 'required', 'file', ...$file],
        ];
    }

    /**
     * A wrong video is explained by the format to export, not by MIME types.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        /** @var HomeHeroMediaSlot $slot */
        $slot = $this->route('slot');

        $format = match (true) {
            $slot->isMp4() => __('This video is not an H.264 MP4. Export it as MP4 (H.264) and upload it again.'),
            $slot->isWebm() => __('This is not a WebM video.'),
            default => null,
        };

        return $format === null ? [] : [
            'file.extensions' => $format,
            'file.mimetypes' => $format,
        ];
    }
}
