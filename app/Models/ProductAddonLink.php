<?php

namespace App\Models;

use Database\Factories\ProductAddonLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An optional extra the buyer may add on a product page. The add-on is another
 * Simple product; the same one may be linked from many parents.
 */
class ProductAddonLink extends Model
{
    /** @use HasFactory<ProductAddonLinkFactory> */
    use HasFactory;

    /** Most add-ons one product page may offer. */
    public const MAX_PER_PRODUCT = 10;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'addon_product_id',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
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
     * @return BelongsTo<Product, $this>
     */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'addon_product_id');
    }
}
