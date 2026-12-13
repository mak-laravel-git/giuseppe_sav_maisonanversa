<?php

namespace App\Models;

use App\Support\Vat;
use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One product on an order. released_quantity records how much of it has gone back
 * into stock, so no unit is ever given back twice.
 */
class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'product_id',
        'product_variant_id',
        'variant_name',
        'sku',
        'bundle_snapshot',
        'edition_piece_id',
        'edition_number',
        'quantity',
        'unit_amount',
        'released_quantity',
        'vat_rate',
        'vat_amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'edition_number' => 'integer',
            'quantity' => 'integer',
            'unit_amount' => 'decimal:2',
            'released_quantity' => 'integer',
            'vat_rate' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'bundle_snapshot' => 'array',
        ];
    }

    /**
     * Remembers the VAT rate in force when the line was written and the VAT inside
     * it, and keeps that VAT in step while the price or quantity are still being
     * set. Later changes to the site's rate never touch a saved line.
     */
    protected static function booted(): void
    {
        static::saving(function (OrderItem $item): void {
            if ($item->vat_rate === null) {
                $item->vat_rate = Vat::currentRate();
                $item->vat_amount = null;
            }

            if ($item->vat_amount === null || $item->isDirty(['unit_amount', 'quantity'])) {
                $item->vat_amount = Vat::forLine((string) $item->unit_amount, (int) $item->quantity, (string) $item->vat_rate);
            }
        });
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The option that was bought. The name is also kept on the line itself, so the
     * order still reads right when the option is later renamed or removed.
     *
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * The product's name with the option that was bought, as every order, return
     * and packing list shows the line.
     */
    public function displayName(): string
    {
        $name = $this->product?->translated('name') ?? __('Product');

        return filled($this->variant_name) ? $name.' · '.$this->variant_name : $name;
    }

    /**
     * Stock-keeping code frozen on the line when it was bought.
     */
    public function displaySku(): ?string
    {
        $sku = trim((string) ($this->sku ?? ''));

        return $sku !== '' ? $sku : null;
    }

    /**
     * Children frozen on a Set line when it was bought. Quantities are total units
     * to pack (per-set snapshot × this line's quantity). Empty for non-sets.
     *
     * @return list<array{name: string, quantity: int, sku: string|null}>
     */
    public function bundleComposition(): array
    {
        $snapshot = is_array($this->bundle_snapshot) ? $this->bundle_snapshot : [];
        $sets = max(0, (int) $this->quantity);

        if ($snapshot === [] || $sets === 0) {
            return [];
        }

        return collect($snapshot)
            ->map(function (mixed $row) use ($sets): ?array {
                if (! is_array($row)) {
                    return null;
                }

                $perSet = max(0, (int) ($row['quantity'] ?? 0));
                $name = trim((string) ($row['name'] ?? ''));
                $sku = trim((string) ($row['sku'] ?? ''));

                if ($perSet === 0 || $name === '') {
                    return null;
                }

                return [
                    'name' => $name,
                    'quantity' => $perSet * $sets,
                    'sku' => $sku !== '' ? $sku : null,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return HasMany<ReturnItem, $this>
     */
    public function returnItems(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    /**
     * @return BelongsTo<EditionPiece, $this>
     */
    public function editionPiece(): BelongsTo
    {
        return $this->belongsTo(EditionPiece::class);
    }
}
