<?php

namespace App\Models;

use Database\Factories\ProductBundleItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One child product inside a Set (bundle). The bundle sells as one SKU and one
 * price; buying it takes this many units of the child (and of the fixed option
 * when the child has options).
 */
class ProductBundleItem extends Model
{
    /** @use HasFactory<ProductBundleItemFactory> */
    use HasFactory;

    /** Most children one set may hold. */
    public const MAX_PER_BUNDLE = 20;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'bundle_product_id',
        'child_product_id',
        'product_variant_id',
        'quantity',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'bundle_product_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function child(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'child_product_id');
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * How many units of this child one set needs (quantity × how many sets).
     */
    public function unitsFor(int $bundleQuantity): int
    {
        return max(0, $this->quantity) * max(0, $bundleQuantity);
    }
}
