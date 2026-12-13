<?php

namespace App\Models;

use App\Support\Money;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A free option of a stock product (a size, a colour, ...). It has its own stock
 * and, when set, its own price; without one it costs what the product costs. An
 * optional SKU is unique across the catalog when set. The name is typed separately
 * for each language: Dutch is required and is what a language without its own name shows.
 */
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory;

    /** Most options one product may have. */
    public const MAX_PER_PRODUCT = 30;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'name',
        'name_en',
        'name_fr',
        'stock_quantity',
        'amount',
        'sku',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stock_quantity' => 'integer',
            'amount' => 'decimal:2',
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
     * The name in the visitor's language, Dutch when that language has none.
     */
    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $named = match ($locale) {
            'en' => $this->name_en,
            'fr' => $this->name_fr,
            default => null,
        };

        return filled($named) ? (string) $named : (string) $this->name;
    }

    /**
     * What one unit costs: the option's own price, else the product's.
     */
    public function unitAmount(): string
    {
        return (string) ($this->amount ?? $this->product->amount);
    }

    public function hasOwnPrice(): bool
    {
        return $this->amount !== null;
    }

    public function unitAmountInCents(): int
    {
        return Money::toCents($this->unitAmount());
    }
}
