<?php

namespace App\Http\Requests\Maison;

use App\Models\CartGift;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCartGiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() === null || $this->user()->isCustomer();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'is_gift' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:'.CartGift::MESSAGE_MAX_LENGTH],
        ];
    }
}
