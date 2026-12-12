<?php

namespace App\Services\Checkout;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Stripe\StripeCatalog;
use App\Services\Stripe\StripeCustomerGuard;
use App\Support\Money;
use Illuminate\Validation\ValidationException;
use Laravel\Cashier\Checkout;
use RuntimeException;

class FoundingEditionCheckout
{
    public function __construct(
        private StripeCatalog $catalog,
        private StripeCustomerGuard $stripeCustomers,
    ) {}

    /**
     * Create a Stripe Checkout session for a pending product order (EUR).
     *
     * Resolves the Product from the order (any published catalog SKU), syncs the
     * Stripe Catalog price, then opens Checkout. Prefer injecting ProductCheckout.
     *
     * @return array{url: string, session_id: string}
     */
    public function create(Order $order, string $locale, ?User $user = null, ?Payment $payment = null): array
    {
        $this->ensureEuroOnly();

        if (! filled(config('cashier.secret'))) {
            throw ValidationException::withMessages([
                'checkout' => __('Stripe is not configured yet. Add your Stripe keys to continue.'),
            ]);
        }

        $order->loadMissing('product');
        $product = $order->product ?? Product::founding();

        if ($product === null) {
            throw ValidationException::withMessages([
                'checkout' => __('This product is not available for checkout yet.'),
            ]);
        }

        $product = $this->catalog->sync($product);

        if (blank($product->stripe_price_id)) {
            throw ValidationException::withMessages([
                'checkout' => __('Unable to create a Stripe price for this product. Try again shortly.'),
            ]);
        }

        $payment ??= $order->latestPayment;

        $lineItems = $this->lineItems($order, $product);

        $metadata = [
            'order_id' => (string) $order->id,
            'product_id' => (string) $product->id,
            'product' => $product->slug,
            'currency' => 'eur',
            'edition_number' => (string) $order->edition_number,
        ];

        if ($payment !== null) {
            $metadata['payment_id'] = (string) $payment->id;
        }

        $sessionOptions = [
            'mode' => 'payment',
            'payment_method_types' => ['card', 'bancontact'],
            'success_url' => route('maison.checkout.success', ['locale' => $locale]).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('maison.checkout.cancel', ['locale' => $locale]).'?session_id={CHECKOUT_SESSION_ID}',
            'adaptive_pricing' => ['enabled' => false],
            'metadata' => $metadata,
            'payment_intent_data' => [
                'metadata' => array_filter([
                    'order_id' => (string) $order->id,
                    'payment_id' => $payment !== null ? (string) $payment->id : null,
                    'product_id' => (string) $product->id,
                    'edition_number' => (string) $order->edition_number,
                ]),
            ],
        ];

        // Stripe allows 30 minutes at the least. Stock and numbers held for an order
        // that is not paid are given back when the session expires, and the
        // scheduled release of unpaid orders covers a webhook that never arrives.
        $sessionOptions['expires_at'] = now()->addMinutes(31)->timestamp;

        if ($user === null) {
            $sessionOptions['customer_email'] = $order->email;
        } else {
            $this->stripeCustomers->forgetIfMissing($user);
            $user->refresh();
        }

        $builder = $user !== null
            ? Checkout::customer($user)
            : Checkout::guest();

        $session = $builder->create($lineItems, $sessionOptions);

        return [
            'url' => $session->url,
            'session_id' => $session->id,
        ];
    }

    /**
     * What Stripe charges for. An order of one unit is the product's own price; an
     * order with several items or units lists each product's price with its
     * quantity, so the payment matches the order total. An option with a price of
     * its own is sent as a price made for that line, because the product's Stripe
     * price would charge the wrong amount.
     *
     * @return array<int|string, int|array<string, mixed>>
     */
    public function lineItems(Order $order, Product $product): array
    {
        $order->loadMissing('items.product');

        if (! $this->hasSeveralUnits($order) && ! $this->hasOwnPrice($order->items->first(), $product)) {
            return [$product->stripe_price_id => 1];
        }

        $lines = [];

        foreach ($order->items as $item) {
            $itemProduct = $item->product_id === $product->id
                ? $product
                : $this->catalog->sync($item->product);

            if ($this->hasOwnPrice($item, $itemProduct)) {
                $name = $itemProduct->defaultLocaleName();

                $lines[] = [
                    'price_data' => [
                        'currency' => 'eur',
                        'unit_amount' => Money::toCents((string) $item->unit_amount),
                        'product_data' => [
                            'name' => filled($item->variant_name) ? $name.' · '.$item->variant_name : $name,
                        ],
                    ],
                    'quantity' => $item->quantity,
                ];

                continue;
            }

            if (blank($itemProduct->stripe_price_id)) {
                throw ValidationException::withMessages([
                    'checkout' => __('Unable to create a Stripe price for this product. Try again shortly.'),
                ]);
            }

            // Several numbers of one edition share a price and add up.
            $lines[$itemProduct->stripe_price_id] = ($lines[$itemProduct->stripe_price_id] ?? 0) + $item->quantity;
        }

        return $lines;
    }

    /**
     * Whether the line costs something else than the product's own price, which is
     * what an option with its own price does.
     */
    private function hasOwnPrice(?OrderItem $item, Product $product): bool
    {
        return $item !== null
            && $item->product_variant_id !== null
            && Money::toCents((string) $item->unit_amount) !== $product->amountInCents();
    }

    private function hasSeveralUnits(Order $order): bool
    {
        $order->loadMissing('items.product');

        return $order->items->count() > 1 || (int) $order->items->first()?->quantity > 1;
    }

    private function ensureEuroOnly(): void
    {
        $currency = strtolower((string) config('cashier.currency', 'eur'));

        if ($currency !== 'eur') {
            throw new RuntimeException('Maison Anversa checkout only supports EUR.');
        }
    }
}
