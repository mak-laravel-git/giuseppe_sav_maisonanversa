<?php

namespace App\Http\Controllers\Maison;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\EditionSoldOutException;
use App\Exceptions\EditionUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Maison\CheckoutRequest;
use App\Models\EditionPiece;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Checkout\CheckoutSessionReconciler;
use App\Services\Checkout\OrderFulfillment;
use App\Services\Checkout\ProductCheckout;
use App\Services\Edition\EditionAllocator;
use App\Services\Edition\EditionInventory;
use App\Services\Edition\SimpleStock;
use App\Support\StorefrontGates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CheckoutController extends Controller
{
    /**
     * Start a Stripe Checkout session for a published product (EUR).
     *
     * Omitting product_id falls back to the founding SKU (heritage / home CTA).
     */
    public function store(
        CheckoutRequest $request,
        string $locale,
        ProductCheckout $checkout,
        EditionAllocator $allocator,
        EditionInventory $inventory,
        OrderFulfillment $fulfillment,
    ): SymfonyResponse {
        if (! StorefrontGates::purchasesEnabled()) {
            throw ValidationException::withMessages([
                'checkout' => __('Reservations are temporarily paused. Please try again soon.'),
            ]);
        }

        $product = $request->resolveProduct();

        $allocator->releaseExpiredHolds();

        if ($product !== null) {
            $fulfillment->cancelAbandonedCheckouts($request->user(), $product);
            $product->refresh();
        }

        $heldByBuyer = false;

        if ($product?->isLimitedEdition()) {
            $editionPieceId = $request->integer('edition_piece_id') ?: null;
            $piece = $editionPieceId !== null
                ? EditionPiece::query()->whereKey($editionPieceId)->first()
                : null;
            $heldByBuyer = $piece?->isHeldBy($request->user()) ?? false;
        }

        if ($product === null || ($inventory->snapshot($product)['available'] === 0 && ! $heldByBuyer)) {
            throw ValidationException::withMessages([
                'checkout' => __(':product is sold out.', [
                    'product' => $product?->translated('name') ?? __('Heritage Nº 001'),
                ]),
            ]);
        }

        if ($product->hasVariants()) {
            throw ValidationException::withMessages([
                'checkout' => __('Please choose an option and add this product to your bag.'),
            ]);
        }

        // Sets take several children's stock and need a frozen snapshot on the order
        // line; that path lives on the bag checkout, not the single-product CTA.
        if ($product->isBundle()) {
            throw ValidationException::withMessages([
                'checkout' => __('Please add this set to your bag to check out.'),
            ]);
        }

        try {
            $checkoutUrl = DB::transaction(function () use ($request, $locale, $checkout, $allocator, $product): string {
                $data = $request->validated();

                $order = Order::query()->create([
                    'user_id' => $request->user()->id,
                    'product_id' => $product->id,
                    'status' => OrderStatus::Incomplete,
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'locale' => $locale,
                    'phone' => $data['phone'] ?? null,
                    'shipping_line1' => $data['shipping_line1'],
                    'shipping_line2' => $data['shipping_line2'] ?? null,
                    'shipping_city' => $data['shipping_city'],
                    'shipping_postal_code' => $data['shipping_postal_code'],
                    'shipping_country' => $data['shipping_country'],
                    'monogram' => null,
                    'gift_wrap' => (bool) ($data['gift_wrap'] ?? false),
                    'gift_message' => $data['gift_message'] ?? null,
                    'currency' => $product->currency,
                    'amount' => $product->amount,
                ]);

                if ($product->isLimitedEdition()) {
                    $allocator->hold($order, isset($data['edition_piece_id']) ? (int) $data['edition_piece_id'] : null);
                } else {
                    app(SimpleStock::class)->reserve($product);
                }

                $payment = Payment::query()->create([
                    'order_id' => $order->id,
                    'status' => PaymentStatus::Pending,
                    'amount' => $product->amount,
                    'currency' => $product->currency,
                    'provider' => 'stripe',
                ]);

                $session = $checkout->create($order, $locale, $request->user(), $payment);

                $payment->update([
                    'stripe_checkout_session_id' => $session['session_id'],
                ]);

                $order->update([
                    'stripe_checkout_session_id' => $session['session_id'],
                ]);

                return $session['url'];
            });
        } catch (EditionSoldOutException) {
            throw ValidationException::withMessages([
                'checkout' => __(':product is sold out.', [
                    'product' => $product->translated('name'),
                ]),
            ]);
        } catch (EditionUnavailableException) {
            throw ValidationException::withMessages([
                'edition_piece_id' => __('This edition number is no longer available. Please choose another.'),
            ]);
        }

        return Inertia::location($checkoutUrl);
    }

    /**
     * Landing page after Stripe Checkout.
     *
     * The webhook remains the primary confirmation. When it has not arrived, reconcile
     * the Checkout Session with Stripe before rendering so a succeeded payment can leave pending.
     */
    public function success(
        Request $request,
        string $locale,
        CheckoutSessionReconciler $reconciler,
    ): Response {
        $sessionId = $request->string('session_id')->toString();
        $order = $this->orderForCheckoutSession($sessionId);

        if ($order !== null && $sessionId !== '') {
            $order = $reconciler->reconcile($order, $sessionId);
        }

        $paid = $order?->isPaid() ?? false;

        return Inertia::render('maison/checkout-success', [
            'paid' => $paid,
            'pendingConfirmation' => $sessionId !== '' && ! $paid,
            'editionNumber' => $order?->edition_number !== null
                ? (string) $order->edition_number
                : null,
            'orderId' => $order?->id,
            'orderReference' => $order?->reference(),
            'purchase' => $paid && $order !== null ? $this->purchaseEvent($order) : null,
            'items' => $order !== null && $order->items()->count() > 1
                ? $order->items()->with('product')->get()->map(fn ($item): array => [
                    'name' => $item->product?->translated('name') ?? __('Product'),
                    'quantity' => $item->quantity,
                    'edition_number' => $item->edition_number !== null
                        ? str_pad((string) $item->edition_number, 3, '0', STR_PAD_LEFT)
                        : null,
                ])->values()->all()
                : [],
        ]);
    }

    /**
     * What GA4's purchase event needs: the order and each of its lines.
     *
     * @return array{transaction_id: string, value: float, currency: string, items: list<array{item_id: string, item_name: string, price: float, quantity: int}>}
     */
    private function purchaseEvent(Order $order): array
    {
        return [
            'transaction_id' => (string) $order->reference(),
            'value' => (float) $order->amount,
            'currency' => strtoupper((string) $order->currency),
            'items' => $order->items()->with('product')->get()
                ->map(fn ($item): array => [
                    'item_id' => (string) $item->product_id,
                    'item_name' => (string) ($item->product?->defaultLocaleName() ?? __('Product')),
                    'price' => (float) $item->unit_amount,
                    'quantity' => (int) $item->quantity,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Landing page when the customer cancels Stripe Checkout.
     */
    public function cancel(
        Request $request,
        string $locale,
        OrderFulfillment $fulfillment,
    ): Response {
        $sessionId = $request->string('session_id')->toString();

        if ($sessionId !== '') {
            $fulfillment->markCanceledBySessionId($sessionId);
        }

        return Inertia::render('maison/checkout-cancel');
    }

    private function orderForCheckoutSession(string $sessionId): ?Order
    {
        if ($sessionId === '') {
            return null;
        }

        return Order::query()
            ->where(function ($query) use ($sessionId): void {
                $query->where('stripe_checkout_session_id', $sessionId)
                    ->orWhereHas(
                        'payments',
                        fn ($payments) => $payments->where('stripe_checkout_session_id', $sessionId),
                    );
            })
            ->first();
    }
}
