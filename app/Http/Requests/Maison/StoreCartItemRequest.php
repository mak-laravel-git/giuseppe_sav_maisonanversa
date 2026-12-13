<?php

namespace App\Http\Requests\Maison;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCartItemRequest extends FormRequest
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
            'product_id' => [
                'required',
                'integer',
                Rule::exists((new Product)->getTable(), 'id')->where('is_published', true),
            ],
            'edition_piece_id' => ['sometimes', 'nullable', 'integer', Rule::exists('edition_pieces', 'id')],
            'product_variant_id' => ['sometimes', 'nullable', 'integer', Rule::exists('product_variants', 'id')],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:'.(int) config('maison.checkout.cart_max_quantity', 10)],
            'addon_product_ids' => ['sometimes', 'array', 'max:10'],
            'addon_product_ids.*' => ['integer', 'distinct', 'exists:products,id'],
            'addon_variants' => ['sometimes', 'array'],
            'addon_variants.*' => ['nullable', 'integer', 'exists:product_variants,id'],
        ];
    }
}
