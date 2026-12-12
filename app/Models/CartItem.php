<?php

namespace App\Models;

use App\Support\Money;
use Database\Factories\CartItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Something a member means to buy. A cart holds nothing back: stock and edition
 * numbers are only taken when the member starts to pay.
 */
class CartItem extends Model
{
    /** @use HasFactory<CartItemFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'guest_cart_id',
        'product_id',
        'product_variant_id',
        'quantity',
        'edition_piece_id',
        'line_key',
        'seen_unit_amount',
    ];

    /**
     * A line is told apart by its product and what was chosen: `line_key` is the
     * number's id for a limited edition, minus the option's id for a product with
     * options, and 0 for a plain product. It always follows the choice, so the
     * unique index on (owner, product, line_key) allows several numbers of one
     * edition and several options of one product, but never the same number or the
     * same option twice.
     */
    protected static function booted(): void
    {
        static::saving(function (CartItem $item): void {
            $item->line_key = $item->edition_piece_id !== null
                ? (int) $item->edition_piece_id
                : -1 * (int) $item->product_variant_id;

            if (($item->user_id !== null) === ($item->guest_cart_id !== null)) {
                throw new LogicException('A bag line belongs to a member or to a guest bag, never both and never none.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'seen_unit_amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<GuestCart, $this>
     */
    public function guestCart(): BelongsTo
    {
        return $this->belongsTo(GuestCart::class);
    }

    /**
     * The number the member picked for a limited edition, if any.
     *
     * @return BelongsTo<EditionPiece, $this>
     */
    public function editionPiece(): BelongsTo
    {
        return $this->belongsTo(EditionPiece::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The option the member chose, for a product that has options.
     *
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * What one unit costs today: the chosen option's price, else the product's.
     */
    public function unitAmount(): string
    {
        return $this->variant !== null
            ? $this->variant->unitAmount()
            : (string) $this->product->amount;
    }

    public function unitAmountInCents(): int
    {
        return Money::toCents($this->unitAmount());
    }
}
