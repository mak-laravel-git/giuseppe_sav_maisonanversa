<?php

namespace App\Models;

use App\Contracts\BagOwner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The bag of a visitor without an account. It is reached with a secret kept in a
 * cookie on their device; only a hash of the secret is stored, so nobody can open
 * a bag from this table. An unused bag expires and lets go of its numbers.
 */
class GuestCart extends Model implements BagOwner
{
    /** Days a guest bag lasts since it was last used. */
    public const LIFETIME_DAYS = 30;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'token_hash',
        'last_seen_at',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class)->orderBy('id');
    }

    /**
     * @return HasOne<CartGift, $this>
     */
    public function cartGift(): HasOne
    {
        return $this->hasOne(CartGift::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function bagOwnerColumn(): string
    {
        return 'guest_cart_id';
    }

    public function holdColumn(): string
    {
        return 'reserved_by_guest_cart_id';
    }

    public function bagOwnerKey(): int
    {
        return (int) $this->getKey();
    }

    public function asUser(): ?User
    {
        return null;
    }
}
