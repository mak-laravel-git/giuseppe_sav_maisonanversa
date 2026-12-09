<?php

namespace App\Models;

use Database\Factories\ProductNotifyRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody who asked to be mailed once when a coming soon product goes on sale.
 * It is not a Heritage Letter signup.
 */
class ProductNotifyRequest extends Model
{
    /** @use HasFactory<ProductNotifyRequestFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'user_id',
        'email',
        'locale',
        'consent_at',
        'consent_ip',
        'notified_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'consent_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<ProductNotifyRequest>  $query
     * @return Builder<ProductNotifyRequest>
     */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereNull('notified_at');
    }
}
