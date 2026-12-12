<?php

namespace App\Contracts;

use App\Models\CartGift;
use App\Models\CartItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Whoever has a bag: a member (their account) or a visitor without an account
 * (a guest bag on their device). The bag, the numbers it holds and the checkout
 * work the same for both; this is the one place they differ.
 */
interface BagOwner
{
    /**
     * @return HasMany<CartItem, covariant $this>
     */
    public function cartItems(): HasMany;

    /**
     * @return HasOne<CartGift, covariant $this>
     */
    public function cartGift(): HasOne;

    /** The cart_items, cart_gifts and edition_pieces column that points at this owner. */
    public function bagOwnerColumn(): string;

    /** The edition_pieces column that says this owner holds the number. */
    public function holdColumn(): string;

    public function bagOwnerKey(): int;

    /** The member behind the bag, or null for a guest. */
    public function asUser(): ?User;
}
