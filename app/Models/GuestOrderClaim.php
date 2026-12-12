<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The single-use link that lets the buyer of a guest order open an account, or
 * add the order to the one they have, with the email the order was paid with.
 * Only a hash of the secret in the link is stored.
 */
class GuestOrderClaim extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'email',
        'token_hash',
        'expires_at',
        'used_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
