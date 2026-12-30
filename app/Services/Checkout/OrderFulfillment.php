<?php

namespace App\Services\Checkout;

use App\Contracts\BagOwner;
use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\EditionUnavailableException;
use App\Jobs\Orders\SendOrderPaidAdminMail;
use App\Jobs\Orders\SendOrderPaidBuyerMail;
use App\Jobs\SendGuestAccountInvitation;
use App\Jobs\SyncOrderToBrevo;
use App\Mail\SoldOutNotice;
use App\Models\CartItem;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderStatusEvent;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Edition\EditionAllocator;
use App\Services\Edition\EditionInventory;
use App\Services\FoundingCircle\FoundingCircleRegistrar;
use App\Services\Stripe\CheckoutSessionExpirer;
use App\Support\MailLocale;
use App\Support\Money;
use App\Support\RefundSummary;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\IdempotencyException;

class OrderFulfillment
{
    public function __construct(
        private EditionAllocator $allocator,
        private EditionInventory $inventory,
        private OrderInventory $orderInventory,
        private FoundingCircleRegistrar $registrar,
        private CheckoutSessionExpirer $checkoutSessions,
    ) {}

    /**
     * Mark payment + order paid from a Stripe Checkout Session (idempotent).
     */
    public function markPaidFromSession(object $session): ?Order
    {
        $payment = $this->findPaymentForSession($session);

        if ($payment === null) {
            return null;
        }

        if (($session->payment_status ?? null) !== 'paid') {
            return $payment->order;
        }

        $order = $payment->order;
        $alreadyPaid = $order->status->isFulfillment();

        $fulfilled = DB::transaction(function () use ($payment, $order, $session): Order {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing('product');

            $intentId = $this->paymentIntentId($session);
            $sessionId = is_string($session->id ?? null) ? $session->id : $lockedPayment->stripe_checkout_session_id;

            if ($locked->status->isFulfillment()) {
                $lockedPayment->fill([
                    'status' => PaymentStatus::Paid,
                    'stripe_checkout_session_id' => $sessionId,
                    'stripe_payment_intent_id' => $intentId ?? $lockedPayment->stripe_payment_intent_id,
                ])->save();

                $locked->fill([
                    'stripe_checkout_session_id' => $sessionId ?? $locked->stripe_checkout_session_id,
                    'stripe_payment_intent_id' => $intentId ?? $locked->stripe_payment_intent_id,
                ])->save();

                return $locked->refresh();
            }

            if ($locked->status !== OrderStatus::Incomplete) {
                return $locked->refresh();
            }

            $lockedPayment->fill([
                'status' => PaymentStatus::Paid,
                'stripe_checkout_session_id' => $sessionId,
                'stripe_payment_intent_id' => $intentId ?? $lockedPayment->stripe_payment_intent_id,
            ])->save();

            if ($locked->product?->isLimitedEdition()) {
                $this->allocator->allocate($locked);
            }

            $this->allocator->allocateOtherItems($locked);

            $locked->fill([
                'status' => OrderStatus::Paid,
                'stripe_checkout_session_id' => $sessionId ?? $locked->stripe_checkout_session_id,
                'stripe_payment_intent_id' => $intentId ?? $locked->stripe_payment_intent_id,
            ])->save();

            OrderStatusEvent::query()->firstOrCreate(
                [
                    'order_id' => $locked->id,
                    'status' => OrderStatus::Paid,
                ],
                [
                    'message' => 'Payment received. Your order has been created.',
                    'user_id' => null,
                ],
            );

            $this->emptyBoughtFromCart($locked);

            $locked->refresh();
            $locked->loadMissing('product', 'user', 'editionPiece');

            if ($locked->user !== null && $locked->product?->slug === Product::FOUNDING_SLUG) {
                $this->registrar->inscribeFromOrder($locked);
            }

            return $locked;
        });

        if (! $alreadyPaid && $fulfilled->status->isFulfillment()) {
            SendOrderPaidBuyerMail::dispatch($fulfilled);
            SendOrderPaidAdminMail::dispatch($fulfilled);
            SyncOrderToBrevo::dispatch($fulfilled);

            if ($fulfilled->user_id === null) {
                SendGuestAccountInvitation::dispatch($fulfilled);
            }

            if ($fulfilled->user_id !== null) {
                notify_user(
                    $fulfilled->user_id,
                    NotificationType::Order,
                    'Order paid',
                    'Your order has been paid.',
                    [
                        'link_url' => route('member.orders.show', [
                            'locale' => $fulfilled->locale ?? config('app.locale'),
                            'order' => $fulfilled->id,
                        ]),
                        'link_label' => 'View order',
                    ],
                );
            }

            // The notice is written about the Founding Edition, so no other
            // product selling out may send it.
            if ($fulfilled->product?->slug === Product::FOUNDING_SLUG
                && $this->inventory->snapshot($fulfilled->product)['soldOut']) {
                $this->notifySoldOut();
            }
        }

        return $fulfilled;
    }

    /**
     * Create a Stripe refund (when a PaymentIntent exists).
     *
     * Null amount = refund all that is left and mark the order refunded (inventory +
     * register). With amount cents = partial refund only; caller handles register and
     * order status.
     *
     * @return array{order: Order, stripe_refund_id: string|null, amount_cents: int}
     *
     * @throws ApiErrorException
     */
    public function refund(Order $order, ?int $amountCents = null, ?string $idempotencyKey = null, ?OrderReturn $return = null): array
    {
        if ($order->status === OrderStatus::Refunded && $amountCents === null) {
            return ['order' => $order, 'stripe_refund_id' => null, 'amount_cents' => 0];
        }

        $order->loadMissing('latestPayment');

        $refund = $this->sendRefund($order, $amountCents, $idempotencyKey, $return);

        if ($amountCents === null) {
            return [
                'order' => $this->markRefunded($order),
                'stripe_refund_id' => $refund['id'],
                'amount_cents' => $refund['cents'],
            ];
        }

        $this->recordPartialRefund($order, $refund['cents']);

        return ['order' => $order->refresh(), 'stripe_refund_id' => $refund['id'], 'amount_cents' => $refund['cents']];
    }

    /**
     * Ends the whole order: all stock, numbers and the register place go back,
     * while no more than the given amount is paid back. An amount that covers
     * everything still owed is an ordinary full refund.
     *
     * @return array{order: Order, stripe_refund_id: string|null, amount_cents: int}
     *
     * @throws ApiErrorException
     */
    public function refundAndClose(Order $order, int $amountCents, ?string $idempotencyKey = null, ?OrderReturn $return = null): array
    {
        if ($order->status === OrderStatus::Refunded || $amountCents >= RefundSummary::refundableCents($order)) {
            return $this->refund($order, null, $idempotencyKey, $return);
        }

        $refund = $this->refund($order, $amountCents, $idempotencyKey, $return);

        return [...$refund, 'order' => $this->markRefunded($order, inFull: false)];
    }

    /**
     * Sends money back through Stripe. Without an amount all that is left goes back.
     * An order without a Stripe payment only gets its amounts recorded.
     *
     * Trying a return again with another amount makes Stripe refuse the key. The first
     * attempt may have gone through without us hearing of it, so that is looked up
     * before a new one is made: the money never goes back twice.
     *
     * @return array{id: string|null, cents: int}
     *
     * @throws ApiErrorException
     */
    private function sendRefund(Order $order, ?int $amountCents, ?string $idempotencyKey, ?OrderReturn $return): array
    {
        $left = RefundSummary::refundableCents($order);
        $cents = $amountCents ?? $left;
        $intentId = $order->latestPayment?->stripe_payment_intent_id
            ?: $order->stripe_payment_intent_id;

        if (blank($intentId) || $cents < 1) {
            return ['id' => null, 'cents' => $cents];
        }

        $payload = ['payment_intent' => $intentId];

        if ($amountCents !== null || $left < Money::toCents((string) $order->amount)) {
            $payload['amount'] = $cents;
        }

        if ($return !== null) {
            $payload['metadata'] = ['order_return_id' => (string) $return->id];
        }

        $refunds = Cashier::stripe()->refunds;

        try {
            $refund = $refunds->create($payload, $idempotencyKey !== null ? ['idempotency_key' => $idempotencyKey] : []);
        } catch (IdempotencyException $exception) {
            if ($return === null) {
                throw $exception;
            }

            $earlier = collect($refunds->all(['payment_intent' => $intentId, 'limit' => 100])->data)
                ->first(fn (object $refund): bool => (string) ($refund->metadata['order_return_id'] ?? '') === (string) $return->id
                    && ! in_array($refund->status, ['failed', 'canceled'], true));

            if ($earlier !== null) {
                return ['id' => (string) $earlier->id, 'cents' => (int) $earlier->amount];
            }

            $refund = $refunds->create($payload, ['idempotency_key' => $idempotencyKey.'-'.$cents]);
        }

        return ['id' => is_string($refund->id ?? null) ? $refund->id : null, 'cents' => $cents];
    }

    private function recordPartialRefund(Order $order, int $cents): void
    {
        $payment = $order->latestPayment;

        if ($payment === null) {
            return;
        }

        $refunded = min(RefundSummary::refundedCents($order) + $cents, Money::toCents((string) $order->amount));

        $payment->fill([
            'status' => PaymentStatus::PartiallyRefunded,
            'refunded_amount' => number_format($refunded / 100, 2, '.', ''),
        ])->save();
    }

    /**
     * Refunds the money of the items in a return and puts those items back: stock
     * to the shelf, a numbered piece to Available. The rest of the order stays
     * paid and with the buyer. Once every unit has come back the order is Refunded.
     *
     * @return array{order: Order, stripe_refund_id: string|null, amount_cents: int}
     *
     * @throws ApiErrorException
     */
    public function refundReturnedItems(Order $order, OrderReturn $return, int $amountCents, ?string $idempotencyKey = null): array
    {
        $order->loadMissing('latestPayment');

        $refund = $this->sendRefund($order, $amountCents, $idempotencyKey, $return);
        $this->recordPartialRefund($order, $refund['cents']);

        $updated = DB::transaction(function () use ($order, $return): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing('product', 'latestPayment', 'items');

            $includesRacket = $return->includesFoundingRacket();

            $childGroups = [];

            foreach ($return->items()->with('orderItem')->get() as $returnItem) {
                if ($returnItem->orderItem === null) {
                    continue;
                }

                if ($returnItem->isBundleChild()) {
                    $childGroups[$returnItem->order_item_id][] = [
                        'product_id' => (int) $returnItem->bundle_child_product_id,
                        'variant_id' => $returnItem->bundle_child_variant_id !== null
                            ? (int) $returnItem->bundle_child_variant_id
                            : null,
                        'quantity' => (int) $returnItem->quantity,
                    ];

                    continue;
                }

                $this->orderInventory->releaseUnits($locked, $returnItem->orderItem, $returnItem->quantity);
            }

            foreach ($childGroups as $orderItemId => $children) {
                $orderItem = $locked->items->firstWhere('id', (int) $orderItemId);

                if ($orderItem !== null) {
                    $this->orderInventory->releaseBundleChildren($locked, $orderItem, $children);
                }
            }

            if ($includesRacket) {
                $this->registrar->releaseForOrder($locked);
            }

            $everythingBack = $locked->items()->get()
                ->every(fn (OrderItem $item): bool => $item->released_quantity >= $item->quantity);

            $locked->latestPayment?->fill([
                'status' => RefundSummary::refundableCents($locked) === 0
                    ? PaymentStatus::Refunded
                    : PaymentStatus::PartiallyRefunded,
            ])->save();

            if ($everythingBack && $locked->status !== OrderStatus::Refunded) {
                $locked->fill(['status' => OrderStatus::Refunded])->save();

                OrderStatusEvent::query()->firstOrCreate(
                    ['order_id' => $locked->id, 'status' => OrderStatus::Refunded],
                    ['message' => 'Payment refunded.', 'user_id' => null],
                );
            }

            return $locked->refresh();
        });

        return ['order' => $updated, 'stripe_refund_id' => $refund['id'], 'amount_cents' => $refund['cents']];
    }

    /**
     * Mark an order refunded from a Stripe charge.refunded webhook (idempotent, no Stripe call).
     */
    public function markRefundedFromPaymentIntent(?string $paymentIntentId): ?Order
    {
        if ($paymentIntentId === null || $paymentIntentId === '') {
            return null;
        }

        $payment = Payment::query()
            ->where('stripe_payment_intent_id', $paymentIntentId)
            ->first();

        if ($payment !== null) {
            return $this->markRefunded($payment->order);
        }

        $order = Order::query()
            ->where('stripe_payment_intent_id', $paymentIntentId)
            ->first();

        if ($order === null) {
            return null;
        }

        return $this->markRefunded($order);
    }

    /**
     * Restore inventory and set payment + order to refunded (idempotent). Not in full
     * means part of the money was kept; the amount paid back is then already recorded.
     */
    public function markRefunded(Order $order, bool $inFull = true): Order
    {
        return DB::transaction(function () use ($order, $inFull): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing('product', 'latestPayment');

            if ($inFull) {
                $locked->latestPayment?->fill([
                    'status' => PaymentStatus::Refunded,
                    'refunded_amount' => $locked->amount,
                ])->save();
            }

            if ($locked->status === OrderStatus::Refunded) {
                return $locked;
            }

            $this->registrar->releaseForOrder($locked);
            $this->orderInventory->release($locked);

            $locked->fill(['status' => OrderStatus::Refunded])->save();

            OrderStatusEvent::query()->firstOrCreate(
                [
                    'order_id' => $locked->id,
                    'status' => OrderStatus::Refunded,
                ],
                [
                    'message' => 'Payment refunded.',
                    'user_id' => null,
                ],
            );

            return $locked->refresh();
        });
    }

    /**
     * Mark payment + order failed from a Stripe Checkout Session (idempotent).
     */
    public function markFailedFromSession(object $session): ?Order
    {
        $payment = $this->findPaymentForSession($session);

        if ($payment === null) {
            return null;
        }

        return DB::transaction(function () use ($payment, $session): Order {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            /** @var Order $locked */
            $locked = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing('product');

            if ($locked->status->isFulfillment()) {
                return $locked;
            }

            $this->releaseInventoryOnCancel($locked);

            $intentId = $this->paymentIntentId($session);
            $sessionId = is_string($session->id ?? null) ? $session->id : $lockedPayment->stripe_checkout_session_id;

            $lockedPayment->fill([
                'status' => PaymentStatus::Failed,
                'stripe_checkout_session_id' => $sessionId,
                'stripe_payment_intent_id' => $intentId ?? $lockedPayment->stripe_payment_intent_id,
            ])->save();

            $locked->fill([
                'status' => OrderStatus::Failed,
                'stripe_checkout_session_id' => $sessionId ?? $locked->stripe_checkout_session_id,
                'stripe_payment_intent_id' => $intentId ?? $locked->stripe_payment_intent_id,
            ])->save();

            OrderStatusEvent::query()->firstOrCreate(
                [
                    'order_id' => $locked->id,
                    'status' => OrderStatus::Failed,
                ],
                [
                    'message' => 'Payment failed. The reservation has been released.',
                    'user_id' => null,
                ],
            );

            return $locked->refresh();
        });
    }

    /**
     * Best-effort cancel for an incomplete checkout session.
     */
    public function markCanceledBySessionId(?string $sessionId): ?Order
    {
        if ($sessionId === null || $sessionId === '') {
            return null;
        }

        $payment = Payment::query()
            ->where('stripe_checkout_session_id', $sessionId)
            ->first();

        $order = $payment?->order
            ?? Order::query()->where('stripe_checkout_session_id', $sessionId)->first();

        if ($order === null || $order->status !== OrderStatus::Incomplete) {
            return $order;
        }

        return DB::transaction(function () use ($order, $payment, $sessionId): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing('product');

            if ($locked->status !== OrderStatus::Incomplete) {
                return $locked;
            }

            $this->releaseInventoryOnCancel($locked);

            if ($payment !== null) {
                /** @var Payment $lockedPayment */
                $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

                if ($lockedPayment->status === PaymentStatus::Pending) {
                    $lockedPayment->fill([
                        'status' => PaymentStatus::Canceled,
                        'stripe_checkout_session_id' => $sessionId,
                    ])->save();
                }
            } else {
                Payment::query()
                    ->where('order_id', $locked->id)
                    ->where('status', PaymentStatus::Pending)
                    ->update(['status' => PaymentStatus::Canceled->value]);
            }

            $locked->fill(['status' => OrderStatus::Canceled])->save();

            OrderStatusEvent::query()->firstOrCreate(
                [
                    'order_id' => $locked->id,
                    'status' => OrderStatus::Canceled,
                ],
                [
                    'message' => 'Checkout canceled. The reservation has been released.',
                    'user_id' => null,
                ],
            );

            return $locked->refresh();
        });
    }

    /**
     * The buyer came back from Stripe without paying. The order is closed, and the
     * numbers that are still in their bag are held for them again for the bag's hold
     * time, so the bag is as they left it. An order whose session can still be paid,
     * or was paid just now, is left alone: its numbers stay held for the buyer.
     */
    public function returnToBag(string $sessionId): void
    {
        $order = Order::query()
            ->where('stripe_checkout_session_id', $sessionId)
            ->where('status', OrderStatus::Incomplete)
            ->first();

        if ($order === null) {
            return;
        }

        // Read first: Stripe's own notice that the session expired can close the
        // order, and take the numbers off it, before the lines below run.
        $pieceIds = $order->items()->whereNotNull('edition_piece_id')->pluck('edition_piece_id');

        if (! $this->checkoutSessions->expireAndConfirm($sessionId)) {
            return;
        }

        DB::transaction(function () use ($sessionId, $pieceIds): void {
            $closed = $this->markCanceledBySessionId($sessionId)?->refresh();
            $owner = $closed?->bagOwner();

            if ($owner === null || $closed->status !== OrderStatus::Canceled) {
                return;
            }

            $owner->cartItems()
                ->with('product')
                ->whereIn('edition_piece_id', $pieceIds)
                ->get()
                ->each(function (CartItem $line) use ($owner): void {
                    try {
                        $this->allocator->holdForUser($owner, $line->product, (int) $line->edition_piece_id, keepOthers: true);
                    } catch (EditionUnavailableException) {
                        // Somebody else has the number by now; the bag drops the line and says so.
                    }
                });
        });
    }

    public function markExpiredBySessionId(?string $sessionId): ?Order
    {
        return $this->markCanceledBySessionId($sessionId);
    }

    /**
     * A buyer who left Stripe with the back button still holds a unit of a stock
     * product. Before they check out again, close those orders. One whose session
     * can still be paid keeps its unit.
     */
    public function cancelAbandonedCheckouts(User $user, Product $product): void
    {
        if (! $product->isSimple()) {
            return;
        }

        Order::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->where('status', OrderStatus::Incomplete)
            ->orderBy('id')
            ->get()
            ->each(function (Order $order): void {
                if ($this->checkoutSessions->expireAndConfirm($order->stripe_checkout_session_id)) {
                    $this->cancelIncomplete($order, 'Checkout canceled. The reservation has been released.');
                }
            });
    }

    /**
     * A new cart checkout replaces the buyer's unpaid ones for the same products,
     * stock products and numbers alike. One whose Stripe session can still be paid
     * is left alone, and the checkout then finds its stock or number taken.
     *
     * @param  Collection<int, Product>  $products
     */
    public function cancelAbandonedCheckoutsFor(BagOwner $owner, Collection $products): void
    {
        Order::query()
            ->where($owner->bagOwnerColumn(), $owner->bagOwnerKey())
            ->where('status', OrderStatus::Incomplete)
            ->whereHas('items', fn ($items) => $items->whereIn('product_id', $products->pluck('id')))
            ->orderBy('id')
            ->get()
            ->each(function (Order $order): void {
                if ($this->checkoutSessions->expireAndConfirm($order->stripe_checkout_session_id)) {
                    $this->cancelIncomplete($order, 'Checkout canceled. The reservation has been released.');
                }
            });
    }

    /**
     * Cancels the orders that were started but not paid within the allowed time and
     * gives their stock and numbers back. An order whose Stripe session can still
     * be paid, or was paid just now, is left alone.
     *
     * @return int Orders cancelled.
     */
    public function releaseUnpaidOrders(): int
    {
        $cancelled = 0;
        $limit = now()->subMinutes((int) config('maison.checkout.unpaid_order_minutes', 35));

        Order::query()
            ->where('status', OrderStatus::Incomplete)
            ->where('created_at', '<', $limit)
            ->orderBy('id')
            ->each(function (Order $order) use (&$cancelled): void {
                if (! $this->checkoutSessions->expireAndConfirm($order->stripe_checkout_session_id)) {
                    return;
                }

                $closed = $this->cancelIncomplete($order, 'Checkout canceled. The reservation has been released.');

                if ($closed->status === OrderStatus::Canceled) {
                    $cancelled++;
                }
            });

        return $cancelled;
    }

    /**
     * Admin or system cancel of an incomplete order: release inventory and cancel pending payment.
     */
    public function cancelIncomplete(Order $order, string $message, ?User $admin = null): Order
    {
        return DB::transaction(function () use ($order, $message, $admin): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing('product');

            if ($locked->status !== OrderStatus::Incomplete) {
                return $locked->refresh();
            }

            $this->releaseInventoryOnCancel($locked);

            Payment::query()
                ->where('order_id', $locked->id)
                ->where('status', PaymentStatus::Pending)
                ->update(['status' => PaymentStatus::Canceled->value]);

            $locked->fill(['status' => OrderStatus::Canceled])->save();

            OrderStatusEvent::query()->create([
                'order_id' => $locked->id,
                'status' => OrderStatus::Canceled,
                'message' => $message,
                'user_id' => $admin?->id,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * What was paid for leaves the cart, so a finished order cannot be bought twice
     * from it. Only a paid order does this: an abandoned checkout keeps the cart.
     */
    private function emptyBoughtFromCart(Order $order): void
    {
        $owner = $order->bagOwner();

        if ($owner === null) {
            return;
        }

        $items = $order->items()->get(['product_id', 'product_variant_id', 'edition_piece_id']);
        $pieceIds = $items->pluck('edition_piece_id')->filter()->all();

        // A numbered line goes by its number, so another number of the same edition
        // that is still in the bag stays there; a stock line goes by its product and
        // its option, so another option of the same product stays too.
        $owner->cartItems()
            ->where(function ($lines) use ($items, $pieceIds): void {
                $lines->whereIn('edition_piece_id', $pieceIds);

                foreach ($items as $item) {
                    $lines->orWhere(fn ($stock) => $stock
                        ->whereNull('edition_piece_id')
                        ->where('product_id', $item->product_id)
                        ->where('product_variant_id', $item->product_variant_id));
                }
            })
            ->delete();
    }

    private function releaseInventoryOnCancel(Order $order): void
    {
        if ($order->product?->isLimitedEdition()) {
            $this->registrar->releaseForOrder($order);
        }

        $this->orderInventory->release($order);
    }

    private function notifySoldOut(): void
    {
        NewsletterSubscriber::query()
            ->where('status', 'subscribed')
            ->each(fn (NewsletterSubscriber $subscriber) => Mail::to($subscriber->email)
                ->locale(MailLocale::resolve($subscriber->locale))
                ->queue(new SoldOutNotice($subscriber)));
    }

    private function findPaymentForSession(object $session): ?Payment
    {
        $metadata = $session->metadata ?? [];
        $paymentId = null;
        $orderId = null;

        if (is_array($metadata)) {
            $paymentId = $metadata['payment_id'] ?? null;
            $orderId = $metadata['order_id'] ?? null;
        } elseif (is_object($metadata)) {
            $paymentId = $metadata['payment_id'] ?? $metadata->payment_id ?? null;
            $orderId = $metadata['order_id'] ?? $metadata->order_id ?? null;
        }

        if ($paymentId !== null && $paymentId !== '') {
            $payment = Payment::query()->with('order')->find($paymentId);

            if ($payment !== null) {
                return $payment;
            }
        }

        $sessionId = $session->id ?? null;

        if (is_string($sessionId) && $sessionId !== '') {
            $payment = Payment::query()
                ->with('order')
                ->where('stripe_checkout_session_id', $sessionId)
                ->first();

            if ($payment !== null) {
                return $payment;
            }
        }

        $order = null;

        if ($orderId !== null && $orderId !== '') {
            $order = Order::query()->find($orderId);
        }

        if ($order === null && is_string($sessionId) && $sessionId !== '') {
            $order = Order::query()
                ->where('stripe_checkout_session_id', $sessionId)
                ->first();
        }

        if ($order === null) {
            return null;
        }

        $payment = $order->latestPayment;

        if ($payment !== null) {
            return $payment->loadMissing('order');
        }

        return Payment::query()->create([
            'order_id' => $order->id,
            'status' => PaymentStatus::Pending,
            'amount' => $order->amount,
            'currency' => $order->currency,
            'provider' => 'stripe',
            'stripe_checkout_session_id' => is_string($sessionId) ? $sessionId : $order->stripe_checkout_session_id,
            'stripe_payment_intent_id' => $order->stripe_payment_intent_id,
        ])->load('order');
    }

    private function paymentIntentId(object $session): ?string
    {
        $paymentIntent = $session->payment_intent ?? null;

        if (is_string($paymentIntent) && $paymentIntent !== '') {
            return $paymentIntent;
        }

        if (is_object($paymentIntent) && isset($paymentIntent->id)) {
            return (string) $paymentIntent->id;
        }

        return null;
    }
}
