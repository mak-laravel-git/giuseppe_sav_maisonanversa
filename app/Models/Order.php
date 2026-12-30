<?php

namespace App\Models;

use App\Contracts\BagOwner;
use App\Enums\OrderStatus;
use App\Support\Carrier;
use App\Support\CatalogSku;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'guest_cart_id',
        'product_id',
        'edition_piece_id',
        'status',
        'name',
        'email',
        'locale',
        'phone',
        'shipping_line1',
        'shipping_line2',
        'shipping_city',
        'shipping_postal_code',
        'shipping_country',
        'edition_number',
        'monogram',
        'gift_wrap',
        'gift_message',
        'currency',
        'amount',
        'stripe_checkout_session_id',
        'stripe_payment_intent_id',
        'processing_at',
        'shipped_at',
        'carrier',
        'tracking_number',
        'tracking_url',
        'delivered_at',
        'delivered_on',
        'return_deadline_at',
        'follow_up_sent_at',
        'customer_cancelled_at',
        'customer_cancelled_editions',
    ];

    /**
     * An order's own product and edition columns describe its first item. The item
     * is created with the order and follows every later change of number, so the
     * two cannot drift apart.
     */
    protected static function booted(): void
    {
        static::created(function (Order $order): void {
            $order->loadMissing('product');

            $order->items()->create([
                'product_id' => $order->product_id,
                'edition_piece_id' => $order->edition_piece_id,
                'edition_number' => $order->edition_number,
                'sku' => $order->product !== null
                    ? CatalogSku::forLine(
                        $order->product,
                        null,
                        $order->edition_number !== null ? (int) $order->edition_number : null,
                    )
                    : null,
                'quantity' => 1,
                'unit_amount' => $order->amount,
                'released_quantity' => in_array($order->status, [OrderStatus::Canceled, OrderStatus::Failed, OrderStatus::Refunded], true) ? 1 : 0,
            ]);
        });

        static::updated(function (Order $order): void {
            if (! $order->wasChanged(['edition_piece_id', 'edition_number'])) {
                return;
            }

            // Only the first item: later items of the same product carry numbers of
            // their own.
            $first = $order->items()->where('product_id', $order->product_id)->first();

            $first?->update([
                'edition_piece_id' => $order->edition_piece_id,
                'edition_number' => $order->edition_number,
                'sku' => $order->product !== null && $order->edition_number !== null
                    ? CatalogSku::forLine($order->product, null, (int) $order->edition_number)
                    : $first->sku,
            ]);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'edition_number' => 'integer',
            'gift_wrap' => 'boolean',
            'amount' => 'decimal:2',
            'processing_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'delivered_on' => 'date',
            'return_deadline_at' => 'datetime',
            'follow_up_sent_at' => 'datetime',
            'customer_cancelled_at' => 'datetime',
            'customer_cancelled_editions' => 'array',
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
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<GuestCart, $this>
     */
    public function guestCart(): BelongsTo
    {
        return $this->belongsTo(GuestCart::class);
    }

    /**
     * Whose bag the order was paid from: the member's, or the guest bag of a buyer
     * without an account.
     */
    public function bagOwner(): ?BagOwner
    {
        return $this->user ?? $this->guestCart;
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<EditionPiece, $this>
     */
    public function editionPiece(): BelongsTo
    {
        return $this->belongsTo(EditionPiece::class);
    }

    /**
     * @return HasMany<OrderStatusEvent, $this>
     */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(OrderStatusEvent::class)->orderBy('created_at');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * @return HasMany<OrderReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class);
    }

    public function isPaid(): bool
    {
        return $this->status->isFulfillment();
    }

    /**
     * The customer cancelled this order before it was shipped and got the money back.
     */
    public function wasCancelledByCustomer(): bool
    {
        return $this->customer_cancelled_at !== null && $this->status === OrderStatus::Refunded;
    }

    /**
     * The number a cancelled line carried. The line itself no longer has it: the
     * number went back on sale with the cancellation.
     */
    public function cancelledEditionOf(OrderItem $item): ?int
    {
        $number = $this->customer_cancelled_editions[$item->id] ?? null;

        return $number !== null ? (int) $number : null;
    }

    public function isShipped(): bool
    {
        return $this->shipped_at !== null
            || in_array($this->status, [OrderStatus::Shipped, OrderStatus::Delivered], true);
    }

    /**
     * @return array{line1: string, line2: string|null, city: string, postal_code: string, country: string}
     */
    public function shippingAddress(): array
    {
        return [
            'line1' => (string) ($this->shipping_line1 ?? ''),
            'line2' => $this->shipping_line2,
            'city' => (string) ($this->shipping_city ?? ''),
            'postal_code' => (string) ($this->shipping_postal_code ?? ''),
            'country' => (string) ($this->shipping_country ?? ''),
        ];
    }

    /**
     * Where the parcel is, for the buyer: null until a tracking number is known.
     *
     * @return array{carrier: string, number: string, url: string|null}|null
     */
    public function tracking(?string $locale = null): ?array
    {
        if (blank($this->tracking_number)) {
            return null;
        }

        return [
            'carrier' => (string) Carrier::label($this->carrier),
            'number' => (string) $this->tracking_number,
            'url' => $this->tracking_url ?: Carrier::trackingUrl(
                $this->carrier,
                $this->tracking_number,
                $locale ?? app()->getLocale(),
                $this->shipping_postal_code,
                $this->shipping_country,
            ),
        ];
    }

    public function reference(): string
    {
        return 'MA-'.($this->created_at?->format('Y') ?? now()->format('Y')).'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
