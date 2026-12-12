<?php

namespace App\Http\Requests\Maison;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCartItemRequest extends FormRequest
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
            'edition_piece_id' => ['sometimes', 'integer', Rule::exists('edition_pieces', 'id')],
            'quantity' => ['required_without:edition_piece_id', 'integer', 'min:1', 'max:'.(int) config('maison.checkout.cart_max_quantity', 10)],
        ];
    }
}
