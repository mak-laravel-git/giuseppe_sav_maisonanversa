<?php

namespace App\Services\Checkout;

use App\Enums\EditionPieceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\EditionSoldOutException;
use App\Exceptions\EditionUnavailableException;
use App\Models\CartItem;
use App\Models\EditionPiece;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Edition\EditionAllocator;
use App\Services\Edition\SimpleStock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a member's cart into one order and one Stripe payment.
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
    public function start(User $user, Collection $cartItems, array $details, string $locale, array $editionPieces): string
    {
        $this->allocator->releaseExpiredHolds();
        $this->fulfillment->cancelAbandonedCheckoutsFor($user, $cartItems->map(fn (CartItem $item) => $item->product));

        $lines = $this->checkedLines($user, $cartItems, $editionPieces);

        return DB::transaction(function () use ($user, $lines, $details, $locale): string {
            $primary = $this->primaryLine($lines);

            $order = Order::query()->create([
                'user_id' => $user->id,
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

            $this->createItems($order, $primary, $lines);

            foreach ($lines as $line) {
                $this->take($order, $line);
            }

            $payment = Payment::query()->create([
                'order_id' => $order->id,
                'status' => PaymentStatus::Pending,
                'amount' => $order->amount,
                'currency' => $order->currency,
                'provider' => 'stripe',
            ]);

            $session = $this->checkout->create($order->refresh(), $locale, $user, $payment);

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
     * @return list<array{product: Product, quantity: int, piece_id: int|null}>
     *
     * @throws ValidationException
     */
    private function checkedLines(User $user, Collection $cartItems, array $editionPieces): array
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

            $problem = $this->availability->problem($product, $cartItem->quantity, $user);

            if ($problem !== null) {
                $errors["lines.{$product->id}"] = $problem;

                continue;
            }

            $pieceId = $product->isLimitedEdition() ? (int) ($editionPieces[$product->id] ?? 0) : null;

            if ($pieceId !== null && ! $this->pieceIsChoosable($user, $product, $pieceId)) {
                $errors["edition_pieces.{$product->id}"] = $pieceId === 0
                    ? __('Please choose an available edition number.')
                    : __('This edition number is no longer available. Please choose another.');

                continue;
            }

            $lines[] = ['product' => $product, 'quantity' => $cartItem->quantity, 'piece_id' => $pieceId];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['cart' => __('Your cart is empty.')]);
        }

        $tooMany = $this->availability->limitedEditionConflict(array_column($lines, 'product'));

        if ($tooMany !== null) {
            throw ValidationException::withMessages(['cart' => $tooMany]);
        }

        return $lines;
    }

    private function pieceIsChoosable(User $user, Product $product, int $pieceId): bool
    {
        if ($pieceId < 1) {
            return false;
        }

        $piece = EditionPiece::query()
            ->whereKey($pieceId)
            ->where('product_id', $product->id)
            ->first();

        return $piece !== null
            && ! $piece->isArchive()
            && ($piece->status === EditionPieceStatus::Available || $piece->isHeldBy($user));
    }

    /**
     * The order's own product is its limited edition when the cart has one (an
     * order holds one number), otherwise the first line. The founding racket is
     * a limited edition, so its register place is handled as before.
     *
     * @param  list<array{product: Product, quantity: int, piece_id: int|null}>  $lines
     * @return array{product: Product, quantity: int, piece_id: int|null}
     */
    private function primaryLine(array $lines): array
    {
        $collection = collect($lines);

        return $collection->first(fn (array $line): bool => $line['product']->isLimitedEdition()) ?? $lines[0];
    }

    /**
     * @param  list<array{product: Product, quantity: int, piece_id: int|null}>  $lines
     */
    private function total(array $lines): string
    {
        $cents = array_sum(array_map(
            fn (array $line): int => $line['product']->amountInCents() * $line['quantity'],
            $lines,
        ));

        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * Order::created already made the first item at the order total; it is set
     * right here and the rest are added.
     *
     * @param  array{product: Product, quantity: int, piece_id: int|null}  $primary
     * @param  list<array{product: Product, quantity: int, piece_id: int|null}>  $lines
     */
    private function createItems(Order $order, array $primary, array $lines): void
    {
        $first = $order->items()->firstOrFail();
        $first->update([
            'quantity' => $primary['quantity'],
            'unit_amount' => $primary['product']->amount,
        ]);

        foreach ($lines as $line) {
            if ($line['product']->id === $primary['product']->id) {
                continue;
            }

            $order->items()->create([
                'product_id' => $line['product']->id,
                'quantity' => $line['quantity'],
                'unit_amount' => $line['product']->amount,
                'released_quantity' => 0,
            ]);
        }
    }

    /**
     * Takes the stock or the number for one line. A line that cannot be had stops
     * the whole checkout, which rolls everything else back.
     *
     * @param  array{product: Product, quantity: int, piece_id: int|null}  $line
     *
     * @throws ValidationException
     */
    private function take(Order $order, array $line): void
    {
        $product = $line['product'];

        try {
            if (! $product->isLimitedEdition()) {
                $this->stock->reserve($product, $line['quantity']);

                return;
            }

            $this->allocator->hold($order, $line['piece_id']);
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
