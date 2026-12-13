<?php

namespace App\Services\Checkout;

use App\Contracts\BagOwner;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\EditionSoldOutException;
use App\Exceptions\EditionUnavailableException;
use App\Models\CartItem;
use App\Models\EditionPiece;
use App\Models\GuestCart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Edition\BundleStock;
use App\Services\Edition\EditionAllocator;
use App\Services\Edition\SimpleStock;
use App\Support\CatalogSku;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a member's or guest's bag into one order and one Stripe payment.
 *
 * Nothing is held until this runs. Every line is checked again, then stock and
 * edition numbers are taken for all of them or for none. The cart itself is only
 * emptied once the payment succeeds (see OrderFulfillment).
 */
class CartCheckout
{
    public function __construct(
        private EditionAllocator $allocator,
        private SimpleStock $stock,
        private BundleStock $bundleStock,
        private ProductCheckout $checkout,
        private OrderFulfillment $fulfillment,
        private CartAvailability $availability,
    ) {}

    /**
     * @param  Collection<int, CartItem>  $cartItems  The member's cart lines.
     * @param  array<string, mixed>  $details  Validated contact, shipping and gift fields.
     * @param  array<int|string, mixed>  $editionPieces  Product id => the edition piece chosen for it.
     * @return string The Stripe Checkout URL.
     *
     * @throws ValidationException
     */
    public function start(BagOwner $owner, Collection $cartItems, array $details, string $locale, array $editionPieces): string
    {
        $this->allocator->releaseExpiredHolds();
        $this->fulfillment->cancelAbandonedCheckoutsFor($owner, $cartItems->map(fn (CartItem $item) => $item->product));

        $lines = $this->checkedLines($owner, $cartItems, $editionPieces);

        return DB::transaction(function () use ($owner, $lines, $details, $locale): string {
            $primaryIndex = $this->primaryIndex($lines);
            $primary = $lines[$primaryIndex];

            $order = Order::query()->create([
                'user_id' => $owner->asUser()?->id,
                'guest_cart_id' => $owner instanceof GuestCart ? $owner->id : null,
                'product_id' => $primary['product']->id,
                'status' => OrderStatus::Incomplete,
                'name' => $details['name'],
                'email' => $details['email'],
                'locale' => $locale,
                'phone' => $details['phone'] ?? null,
                'shipping_line1' => $details['shipping_line1'],
                'shipping_line2' => $details['shipping_line2'] ?? null,
                'shipping_city' => $details['shipping_city'],
                'shipping_postal_code' => $details['shipping_postal_code'],
                'shipping_country' => $details['shipping_country'],
                'monogram' => null,
                'gift_wrap' => (bool) ($details['gift_wrap'] ?? false),
                'gift_message' => $details['gift_message'] ?? null,
                'currency' => $primary['product']->currency,
                'amount' => $this->total($lines),
            ]);

            $items = $this->createItems($order, $primaryIndex, $lines);

            foreach ($lines as $index => $line) {
                $this->take($order, $line, $items[$index], $index === $primaryIndex);
            }

            $payment = Payment::query()->create([
                'order_id' => $order->id,
                'status' => PaymentStatus::Pending,
                'amount' => $order->amount,
                'currency' => $order->currency,
                'provider' => 'stripe',
            ]);

            $session = $this->checkout->create($order->refresh(), $locale, $owner->asUser(), $payment);

            $payment->update(['stripe_checkout_session_id' => $session['session_id']]);
            $order->update(['stripe_checkout_session_id' => $session['session_id']]);

            return $session['url'];
        });
    }

    /**
     * Looks at every line as it is now and reports all the ones that cannot be
     * bought, so the buyer fixes them in one go.
     *
     * @param  Collection<int, CartItem>  $cartItems
     * @param  array<int|string, mixed>  $editionPieces
     * @return list<array{product: Product, quantity: int, piece_id: int|null, variant: ProductVariant|null, unit_amount: string}>
     *
     * @throws ValidationException
     */
    private function checkedLines(BagOwner $owner, Collection $cartItems, array $editionPieces): array
    {
        $products = Product::query()
            ->whereKey($cartItems->pluck('product_id'))
            ->get()
            ->keyBy('id');

        $lines = [];
        $errors = [];

        foreach ($cartItems as $cartItem) {
            $product = $products->get($cartItem->product_id);

            if ($product === null) {
                continue;
            }

            $problem = $this->availability->problem($product, $cartItem->quantity, $owner, $cartItem->variant);

            if ($problem !== null) {
                $errors["lines.{$product->id}"] = $problem;

                continue;
            }

            $pieceId = $product->isLimitedEdition()
                ? (int) ($cartItem->edition_piece_id ?? $editionPieces[$product->id] ?? 0)
                : null;

            if ($pieceId !== null && ! $this->availability->pieceIsChoosable($owner, $product, $pieceId)) {
                $errors["edition_pieces.{$product->id}"] = $pieceId === 0
                    ? __('Please choose an available edition number.')
                    : __('This edition number is no longer available. Please choose another.');

                continue;
            }

            $lines[] = [
                'product' => $product,
                'quantity' => $cartItem->quantity,
                'piece_id' => $pieceId,
                'variant' => $cartItem->variant,
                'unit_amount' => $cartItem->unitAmount(),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['cart' => __('Your cart is empty.')]);
        }

        return $lines;
    }

    /**
     * The line the order itself hangs on. When the cart has the founding racket it
     * is the founding number with the lowest value, because the Founding Circle
     * grants a single place and it goes to the lowest number; the other numbers
     * are ordinary pieces. Otherwise it is the first limited edition, else the
     * first line. Every other limited line keeps its number on its own item.
     *
     * @param  list<array{product: Product, quantity: int, piece_id: int|null, variant: ProductVariant|null, unit_amount: string}>  $lines
     */
    private function primaryIndex(array $lines): int
    {
        $founding = array_keys(array_filter(
            $lines,
            fn (array $line): bool => $line['product']->slug === Product::FOUNDING_SLUG,
        ));

        if ($founding !== []) {
            return $this->lowestNumberIndex($lines, $founding);
        }

        $limited = array_keys(array_filter($lines, fn (array $line): bool => $line['product']->isLimitedEdition()));

        return $limited[0] ?? array_key_first($lines);
    }

    /**
     * @param  list<array{product: Product, quantity: int, piece_id: int|null, variant: ProductVariant|null, unit_amount: string}>  $lines
     * @param  list<int>  $indexes  Lines of one edition.
     */
    private function lowestNumberIndex(array $lines, array $indexes): int
    {
        $pieces = EditionPiece::query()
            ->whereKey(array_map(fn (int $index): ?int => $lines[$index]['piece_id'], $indexes))
            ->get()
            ->keyBy('id');

        usort($indexes, fn (int $a, int $b): int => ($pieces->get($lines[$a]['piece_id'])?->sequenceNumber() ?? PHP_INT_MAX)
            <=> ($pieces->get($lines[$b]['piece_id'])?->sequenceNumber() ?? PHP_INT_MAX));

        return $indexes[0];
    }

    /**
     * @param  list<array{product: Product, quantity: int, piece_id: int|null, variant: ProductVariant|null, unit_amount: string}>  $lines
     */
    private function total(array $lines): string
    {
        $cents = array_sum(array_map(
            fn (array $line): int => Money::toCents($line['unit_amount']) * $line['quantity'],
            $lines,
        ));

        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * Order::created already made the first item at the order total; it is set
     * right here to the order's own line and the rest are added, one item per line
     * (so one per number of a limited edition).
     *
     * @param  list<array{product: Product, quantity: int, piece_id: int|null, variant: ProductVariant|null, unit_amount: string}>  $lines
     * @return array<int, OrderItem> The item of each line, by the line's index.
     */
    private function createItems(Order $order, int $primaryIndex, array $lines): array
    {
        $first = $order->items()->firstOrFail();
        $first->update([
            'quantity' => $lines[$primaryIndex]['quantity'],
            'unit_amount' => $lines[$primaryIndex]['unit_amount'],
            ...$this->lineCatalogColumns($lines[$primaryIndex]),
            ...$this->bundleColumns($lines[$primaryIndex]['product']),
        ]);

        $items = [$primaryIndex => $first];

        foreach ($lines as $index => $line) {
            if ($index === $primaryIndex) {
                continue;
            }

            $items[$index] = $order->items()->create([
                'product_id' => $line['product']->id,
                'quantity' => $line['quantity'],
                'unit_amount' => $line['unit_amount'],
                'released_quantity' => 0,
                ...$this->lineCatalogColumns($line),
                ...$this->bundleColumns($line['product']),
            ]);
        }

        return $items;
    }

    /**
     * Frozen children of a Set, so cancel and refund still know what stock to give back.
     *
     * @return array{bundle_snapshot: list<array{product_id: int, product_variant_id: int|null, quantity: int, name: string, sku: string|null}>|null}
     */
    private function bundleColumns(Product $product): array
    {
        if (! $product->isBundle()) {
            return ['bundle_snapshot' => null];
        }

        $snapshot = $this->bundleStock->snapshot($product);

        if ($snapshot === []) {
            throw ValidationException::withMessages([
                "lines.{$product->id}" => __(':product is sold out.', ['product' => $product->translated('name')]),
            ]);
        }

        return ['bundle_snapshot' => $snapshot];
    }

    /**
     * The option bought and the catalog SKU frozen on the line so orders, packing
     * slips and emails still show the right code after admin edits.
     *
     * @param  array{product: Product, quantity: int, piece_id: int|null, variant: ProductVariant|null, unit_amount: string}  $line
     * @return array{product_variant_id: int|null, variant_name: string|null, sku: string|null}
     */
    private function lineCatalogColumns(array $line): array
    {
        $variant = $line['variant'];
        $editionNumber = null;

        if ($line['piece_id'] !== null && $line['piece_id'] > 0) {
            $piece = EditionPiece::query()->find($line['piece_id']);
            $editionNumber = $piece?->sequenceNumber();
        }

        return [
            'product_variant_id' => $variant?->id,
            'variant_name' => $variant?->label(),
            'sku' => CatalogSku::forLine($line['product'], $variant, $editionNumber),
        ];
    }

    /**
     * Takes the stock or the number for one line. A line that cannot be had stops
     * the whole checkout, which rolls everything else back.
     *
     * @param  array{product: Product, quantity: int, piece_id: int|null, variant: ProductVariant|null, unit_amount: string}  $line
     *
     * @throws ValidationException
     */
    private function take(Order $order, array $line, OrderItem $item, bool $isOrderOwn): void
    {
        $product = $line['product'];

        try {
            if ($product->isBundle()) {
                $this->bundleStock->reserve($product, $line['quantity']);

                return;
            }

            if (! $product->isLimitedEdition()) {
                $this->stock->reserve($product, $line['quantity'], $line['variant']);

                return;
            }

            if ($isOrderOwn) {
                $this->allocator->hold($order, $line['piece_id']);

                return;
            }

            $this->allocator->holdItem($order, $item, (int) $line['piece_id']);
        } catch (EditionSoldOutException) {
            throw ValidationException::withMessages([
                "lines.{$product->id}" => __(':product is sold out.', ['product' => $product->translated('name')]),
            ]);
        } catch (EditionUnavailableException) {
            throw ValidationException::withMessages([
                "edition_pieces.{$product->id}" => __('This edition number is no longer available. Please choose another.'),
            ]);
        }
    }
}
