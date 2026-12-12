<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether the member's bag is a gift, and the handwritten card that goes with it.
 * One row per member; the whole bag is one gift or none.
 */
class CartGift extends Model
{
    /** Longest handwritten card message. */
    public const MESSAGE_MAX_LENGTH = 250;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'guest_cart_id',
        'is_gift',
        'message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_gift' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
