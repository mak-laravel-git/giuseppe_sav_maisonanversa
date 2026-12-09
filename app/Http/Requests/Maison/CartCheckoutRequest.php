<?php

namespace App\Http\Requests\Maison;

use App\Models\CartItem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/**
 * The same contact, shipping and terms as a single purchase, for the whole cart.
 * The edition numbers chosen for limited editions arrive as product id => piece.
 */
class CartCheckoutRequest extends CheckoutRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), ['product_id', 'edition_piece_id']),
            'edition_pieces' => ['nullable', 'array'],
            'edition_pieces.*' => ['nullable', 'integer'],
        ];
    }

    /**
     * There is no single product to check here: CartCheckout looks at every line
     * and reports all the ones that cannot be bought at once.
     */
    public function withValidator(Validator $validator): void {}

    /**
     * @return Collection<int, CartItem>
     */
    public function cartItems(): Collection
    {
        return $this->user()->cartItems()->with('product')->get();
    }
}
