<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreClubImportRequest extends FormRequest
{
    private const MAX_KILOBYTES = 5120;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * The content is checked by reading it: MIME detection of spreadsheets
     * differs too much between servers to rely on.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['bail', 'required', 'file', 'extensions:csv,xlsx', 'max:'.self::MAX_KILOBYTES],
        ];
    }
}
