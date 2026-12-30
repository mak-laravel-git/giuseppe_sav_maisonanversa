<?php

namespace App\Services\Returns;

use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Jobs\Orders\SendOrderCancelledAdminMail;
use App\Jobs\Orders\SendOrderCancelledBuyerMail;
use App\Jobs\Returns\SendReturnAdminRequestMail;
use App\Jobs\Returns\SendReturnAdminUpdateMail;
use App\Jobs\Returns\SendReturnCustomerMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderStatusEvent;
use App\Models\ReturnEvent;
use App\Models\ReturnItem;
use App\Models\ReturnPhoto;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\FoundingCircle\FoundingCircleRegistrar;
use App\Support\RefundSummary;
use App\Support\ReturnRefundCalculator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use Throwable;

class ReturnService
{
    public function __construct(
        private ReturnEligibility $eligibility,
        private ReturnRefundCalculator $calculator,
        private FoundingCircleRegistrar $registrar,
        private OrderFulfillment $fulfillment,
    ) {}

    /**
     * @param  list<UploadedFile>  $photos
     * @param  array<int|string, int|string>  $items  Order item id => units to return.
     * @param  array<int|string, array<string, int|string>>  $bundleItems  orderItemId => childKey => qty.
     */
    public function request(
        Order $order,
        ?User $actor,
        ?ReturnReason $reason,
        ?string $comment,
        bool $confirmed,
        array $photos = [],
        array $items = [],
        array $bundleItems = [],
    ): OrderReturn {
        if (! $confirmed) {
            throw ValidationException::withMessages([
                'confirmed' => __('I confirm that I want to return these items.'),
            ]);
        }

        if (! $this->eligibility->canRequestReturn($order)) {
            throw ValidationException::withMessages([
                'order' => __('The return window for this order has ended.'),
            ]);
        }

        if ($reason === ReturnReason::Damaged && count($photos) < 1) {
            throw ValidationException::withMessages([
                'photos' => __('Upload at least one photo of the damage.'),
            ]);
        }

        if (count($photos) > (int) config('maison.returns.max_photos')) {
            throw ValidationException::withMessages([
                'photos' => __('You may upload at most :count photos.', [
                    'count' => (int) config('maison.returns.max_photos'),
                ]),
            ]);
        }

        $order->loadMissing('product');

        $selection = $this->selection($order, $items, $bundleItems);

        $return = DB::transaction(function () use ($order, $actor, $reason, $comment, $photos, $selection): OrderReturn {
            $requestedAt = now();

            // Set-children only: admin sets the amount on approve. Priced lines
            // (alone or mixed with children) get a provisional sum; admin may override.
            $amount = null;

            if ($selection['whole']) {
                $amount = $this->calculator->expectedAmount(
                    $order,
                    $selection['lines']->map(fn (array $line): array => [
                        'unit_amount' => $line['item']->unit_amount,
                        'quantity' => $line['quantity'],
                    ]),
                    wholeOrder: true,
                );
            } elseif ($selection['lines']->isNotEmpty()) {
                $amount = $this->calculator->expectedAmount(
                    $order,
                    $selection['lines']->map(fn (array $line): array => [
                        'unit_amount' => $line['item']->unit_amount,
                        'quantity' => $line['quantity'],
                    ]),
                    wholeOrder: false,
                );
            }

            $return = OrderReturn::query()->create([
                'number' => $this->nextNumber(),
                'order_id' => $order->id,
                'user_id' => $actor?->id,
                'status' => ReturnStatus::Requested,
                'reason' => $reason,
                'comment' => $comment,
                'maison_pays_return_shipping' => $reason?->maisonPaysReturnShipping() ?? false,
                'expected_refund_amount' => $amount,
                'requested_at' => $requestedAt,
                'ship_by' => $requestedAt->copy()->addDays((int) config('maison.returns.ship_within_days')),
                'refund_due_by' => $requestedAt->copy()->addDays((int) config('maison.returns.refund_due_days')),
            ]);

            foreach ($selection['lines'] as $line) {
                ReturnItem::query()->create([
                    'order_return_id' => $return->id,
                    'order_item_id' => $line['item']->id,
                    'product_id' => $line['item']->product_id,
                    'edition_piece_id' => $line['item']->edition_piece_id,
                    'quantity' => $line['quantity'],
                    'unit_amount' => $line['item']->unit_amount,
                ]);
            }

            foreach ($selection['children'] as $child) {
                ReturnItem::query()->create([
                    'order_return_id' => $return->id,
                    'order_item_id' => $child['item']->id,
                    'product_id' => $child['item']->product_id,
                    'edition_piece_id' => null,
                    'bundle_child_product_id' => $child['product_id'],
                    'bundle_child_variant_id' => $child['variant_id'],
                    'bundle_child_name' => $child['name'],
                    'quantity' => $child['quantity'],
                    'unit_amount' => '0.00',
                ]);
            }

            foreach (array_values($photos) as $index => $photo) {
                $path = $photo->store('returns/'.$return->id, 'public');
                ReturnPhoto::query()->create([
                    'order_return_id' => $return->id,
                    'path' => $path,
                    'sort_order' => $index,
                ]);
            }

            // Store English source keys; translate on display so locale switches stay correct.
            $this->recordEvent($return, null, ReturnStatus::Requested, $actor, 'Return request submitted.');

            if ($return->includesFoundingRacket()) {
                $this->registrar->markReturningForOrder($order);
            }

            return $return->refresh()->load(['items.product', 'photos', 'order']);
        });

        SendReturnCustomerMail::dispatch($return, 'r1');
        SendReturnAdminRequestMail::dispatch($return);
        $this->notifyBuyer(
            $return,
            'Return requested',
            'Your return request has been submitted.',
        );

        return $return;
    }

    /**
     * Admin allows the customer to ship. Optional amount required when the return
     * has set children and no expected refund yet. An amount below what was paid
     * needs a reason, which the customer reads with the refund.
     */
    public function approve(
        OrderReturn $return,
        User $actor,
        ?string $expectedRefundAmount = null,
        ?string $deductionReason = null,
    ): OrderReturn {
        if ($return->status !== ReturnStatus::Requested) {
            throw ValidationException::withMessages([
                'return' => __('This return cannot be approved.'),
            ]);
        }

        $return->loadMissing('items');
        $needsAmount = $return->items->contains(fn (ReturnItem $item): bool => $item->isBundleChild())
            && $return->expected_refund_amount === null;

        $amount = $expectedRefundAmount !== null ? trim($expectedRefundAmount) : null;

        if ($needsAmount && ($amount === null || $amount === '')) {
            throw ValidationException::withMessages([
                'expected_refund_amount' => __('Enter the refund amount for the selected set items.'),
            ]);
        }

        if ($amount !== null && $amount !== '') {
            $cents = $this->calculator->toCents($amount);

            if ($cents < 1 || $cents > RefundSummary::refundableCents($return->order)) {
                throw ValidationException::withMessages([
                    'expected_refund_amount' => __('The refund amount is invalid.'),
                ]);
            }

            $return->deduction_reason = $this->deductionReason($return, $cents, $deductionReason);
            $return->expected_refund_amount = number_format($cents / 100, 2, '.', '');
        }

        $from = $return->status;
        $return->fill(['status' => ReturnStatus::Approved])->save();
        $this->recordEvent($return, $from, ReturnStatus::Approved, $actor, 'Return request approved.');
        SendReturnCustomerMail::dispatch($return->refresh(), 'approved');
        $this->notifyBuyer($return, 'Return approved', 'Your return was approved. You can ship the parcel.');

        return $return->refresh();
    }

    /**
     * Which units come back. Empty items + empty bundleItems means everything
     * still open (legacy / guest). Whole is true when every unit and every set
     * child is included.
     *
     * @param  array<int|string, int|string>  $items
     * @param  array<int|string, array<string, int|string>>  $bundleItems
     * @return array{
     *     lines: Collection<int, array{item: OrderItem, quantity: int}>,
     *     children: Collection<int, array{item: OrderItem, product_id: int, variant_id: int|null, name: string, quantity: int}>,
     *     whole: bool
     * }
     *
     * @throws ValidationException
     */
    private function selection(Order $order, array $items, array $bundleItems = []): array
    {
        $remaining = $this->eligibility->returnableQuantities($order);
        $remainingChildren = $this->eligibility->returnableBundleChildren($order);
        $orderItems = $order->items()->get()->keyBy('id');

        if ($items === [] && $bundleItems === []) {
            $items = array_filter($remaining, fn (int $left): bool => $left > 0);
            $bundleItems = [];

            foreach ($remainingChildren as $key => $qty) {
                if ($qty < 1) {
                    continue;
                }

                [$orderItemId, $productId, $variantId] = array_map('intval', explode(':', $key));
                $childKey = $productId.':'.$variantId;
                $bundleItems[$orderItemId][$childKey] = $qty;
            }
        }

        $lines = collect();

        foreach ($items as $itemId => $quantity) {
            $item = $orderItems->get((int) $itemId);
            $quantity = (int) $quantity;

            if ($quantity === 0) {
                continue;
            }

            if ($item === null || $quantity < 1 || $quantity > ($remaining[$item->id] ?? 0)) {
                throw ValidationException::withMessages([
                    'items' => __('Choose the items you want to return.'),
                ]);
            }

            $lines->push(['item' => $item, 'quantity' => $quantity]);
        }

        $children = collect();

        foreach ($bundleItems as $orderItemId => $childMap) {
            if (! is_array($childMap)) {
                continue;
            }

            $item = $orderItems->get((int) $orderItemId);

            if ($item === null) {
                throw ValidationException::withMessages([
                    'bundle_items' => __('Choose the items you want to return.'),
                ]);
            }

            $snapshot = is_array($item->bundle_snapshot) ? $item->bundle_snapshot : [];
            $names = [];

            foreach ($snapshot as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $pid = (int) ($row['product_id'] ?? 0);
                $vid = isset($row['product_variant_id']) ? (int) $row['product_variant_id'] : 0;
                $names[$pid.':'.$vid] = (string) ($row['name'] ?? '');
            }

            foreach ($childMap as $childKey => $quantity) {
                $quantity = (int) $quantity;

                if ($quantity === 0) {
                    continue;
                }

                $parts = explode(':', (string) $childKey);
                $productId = (int) ($parts[0] ?? 0);
                $variantId = isset($parts[1]) && (int) $parts[1] > 0 ? (int) $parts[1] : null;
                $eligibilityKey = $this->eligibility->bundleChildKey($item->id, $productId, $variantId);

                if ($productId < 1 || $quantity < 1 || $quantity > ($remainingChildren[$eligibilityKey] ?? 0)) {
                    throw ValidationException::withMessages([
                        'bundle_items' => __('Choose the items you want to return.'),
                    ]);
                }

                $children->push([
                    'item' => $item,
                    'product_id' => $productId,
                    'variant_id' => $variantId,
                    'name' => $names[$productId.':'.($variantId ?? 0)] ?? '',
                    'quantity' => $quantity,
                ]);
            }
        }

        if ($lines->isEmpty() && $children->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => __('Choose the items you want to return.'),
            ]);
        }

        $wholeLines = $orderItems->every(function (OrderItem $item) use ($lines): bool {
            $snapshot = is_array($item->bundle_snapshot) ? $item->bundle_snapshot : [];

            if ($snapshot !== []) {
                return true;
            }

            return $lines->contains(
                fn (array $line): bool => $line['item']->id === $item->id
                    && $line['quantity'] === $item->quantity,
            );
        });

        $wholeChildren = true;

        foreach ($remainingChildren as $key => $left) {
            if ($left < 1) {
                continue;
            }

            [$orderItemId, $productId, $variantId] = array_map('intval', explode(':', $key));
            $match = $children->first(
                fn (array $child): bool => $child['item']->id === $orderItemId
                    && $child['product_id'] === $productId
                    && ($child['variant_id'] ?? null) === ($variantId > 0 ? $variantId : null)
                    && $child['quantity'] === $left,
            );

            if ($match === null) {
                $wholeChildren = false;
                break;
            }
        }

        // Also require every non-set line with remaining qty to be fully selected.
        $nonSetRemaining = collect($remaining)->filter(fn (int $left): bool => $left > 0);
        $wholeNonSet = $nonSetRemaining->every(
            fn (int $left, int $itemId): bool => $lines->contains(
                fn (array $line): bool => $line['item']->id === $itemId && $line['quantity'] === $left,
            ),
        );

        return [
            'lines' => $lines,
            'children' => $children,
            'whole' => $wholeLines && $wholeChildren && $wholeNonSet,
        ];
    }

    public function addTracking(OrderReturn $return, ?User $actor, string $carrier, string $trackingNumber): OrderReturn
    {
        if (! in_array($return->status, [ReturnStatus::Approved, ReturnStatus::InTransit], true)) {
            throw ValidationException::withMessages([
                'tracking' => __('Tracking can no longer be added.'),
            ]);
        }

        $from = $return->status;
        $isNewParcel = $return->tracking_number !== $trackingNumber || $return->carrier !== $carrier;

        $return->fill([
            'carrier' => $carrier,
            'tracking_number' => $trackingNumber,
            'status' => ReturnStatus::InTransit,
        ])->save();

        $this->recordEvent($return, $from, ReturnStatus::InTransit, $actor, 'Tracking number added.');

        if ($isNewParcel && ! $actor?->isAdmin()) {
            SendReturnAdminUpdateMail::dispatch($return->refresh());
        }

        return $return->refresh();
    }

    public function cancel(OrderReturn $return, ?User $actor, ?string $note = null): OrderReturn
    {
        if ($return->status !== ReturnStatus::Requested) {
            throw ValidationException::withMessages([
                'return' => __('This return can no longer be cancelled.'),
            ]);
        }

        $cancelled = $this->transition(
            $return,
            ReturnStatus::Cancelled,
            $actor,
            $note ?? 'Return cancelled.',
            restoreRegister: true,
        );

        SendReturnCustomerMail::dispatch($cancelled, 'cancelled');

        if (! $actor?->isAdmin()) {
            SendReturnAdminUpdateMail::dispatch($cancelled);
        }

        return $cancelled;
    }

    public function markReceived(OrderReturn $return, User $actor): OrderReturn
    {
        if ($return->status !== ReturnStatus::InTransit) {
            throw ValidationException::withMessages([
                'return' => __('This return cannot be marked as received.'),
            ]);
        }

        $from = $return->status;
        $return->fill([
            'status' => ReturnStatus::Received,
            'received_at' => now(),
        ])->save();

        $this->recordEvent($return, $from, ReturnStatus::Received, $actor, 'Package received.');
        SendReturnCustomerMail::dispatch($return->refresh(), 'r2');

        return $return->refresh();
    }

    /**
     * Complete the return with restock. The amount defaults to the one agreed on
     * approval; staff may change it here, up to what can still be refunded on the
     * order. Less than what was paid needs a reason, which the customer reads.
     *
     * All of it is one transaction: when something fails after Stripe answered,
     * nothing is kept here and a new attempt gets the same Stripe refund back.
     *
     * @throws ApiErrorException
     */
    public function refundFull(
        OrderReturn $return,
        User $actor,
        ?string $amountOverride = null,
        ?string $deductionReason = null,
    ): OrderReturn {
        DB::transaction(function () use ($return, $actor, $amountOverride, $deductionReason): void {
            $this->lock($return);
            $this->assertRefundable($return);

            $left = RefundSummary::refundableCents($return->order);
            $paid = RefundSummary::paidCents($return);

            if ($amountOverride !== null && trim($amountOverride) !== '') {
                $cents = $this->calculator->toCents(trim($amountOverride));

                if ($cents < 1 || $cents > $left) {
                    throw ValidationException::withMessages([
                        'refund_amount' => __('The refund amount is invalid.'),
                    ]);
                }
            } elseif ($return->expected_refund_amount !== null) {
                $cents = min($left, $this->calculator->toCents((string) $return->expected_refund_amount));
            } elseif ($paid !== null) {
                $cents = min($left, $paid);
            } else {
                throw ValidationException::withMessages([
                    'refund_amount' => __('Set a refund amount before completing this return.'),
                ]);
            }

            $reason = $this->deductionReason($return, $cents, $deductionReason);
            $result = $this->refundReturnedItems($return, $cents);
            $lowered = $paid !== null && $result['amount_cents'] < $paid;

            $from = $return->status;
            $return->fill([
                'status' => ReturnStatus::Refunded,
                'expected_refund_amount' => number_format($cents / 100, 2, '.', ''),
                'refund_amount' => number_format($result['amount_cents'] / 100, 2, '.', ''),
                'deduction_reason' => $reason,
                'stripe_refund_id' => $result['stripe_refund_id'],
                'resolved_at' => now(),
            ])->save();

            $this->recordEvent(
                $return,
                $from,
                ReturnStatus::Refunded,
                $actor,
                $lowered ? 'Partial refund completed.' : 'Full refund completed.',
            );
        });

        SendReturnCustomerMail::dispatch($return->refresh(), 'r3');
        $this->notifyBuyer($return, 'Return refunded', 'Your return has been refunded.');

        return $return->refresh();
    }

    /**
     * Reads the return again under a lock, so a second click waits for the first
     * and then finds the return completed.
     */
    private function lock(OrderReturn $return): void
    {
        OrderReturn::query()->whereKey($return->id)->lockForUpdate()->first();
        $return->refresh()->load('order.latestPayment', 'order.items', 'items');
    }

    /**
     * The reason for paying back less than was paid. Null when nothing is kept.
     *
     * @throws ValidationException
     */
    private function deductionReason(OrderReturn $return, int $cents, ?string $given): ?string
    {
        $paid = RefundSummary::paidCents($return);
        $reason = trim((string) ($given ?? $return->deduction_reason));

        if ($paid === null) {
            return $reason !== '' ? $reason : null;
        }

        if ($cents >= $paid) {
            return null;
        }

        if ($reason !== '') {
            return $reason;
        }

        if ($cents >= RefundSummary::refundableCents($return->order)) {
            return RefundSummary::ALREADY_REFUNDED;
        }

        throw ValidationException::withMessages([
            'deduction_reason' => __('Give a reason for the lower amount. The customer sees it.'),
        ]);
    }

    /**
     * A return of the whole order closes the order; a return of some of the items
     * puts just those items back.
     *
     * @return array{order: Order, stripe_refund_id: string|null, amount_cents: int}
     */
    private function refundReturnedItems(OrderReturn $return, int $cents): array
    {
        $order = $return->order->loadMissing('items');
        $return->loadMissing('items');

        // A return made before items were recorded was always the whole order.
        $legacy = $return->items->contains(fn ($item): bool => $item->order_item_id === null);
        $hasBundleChildren = $return->items->contains(fn (ReturnItem $item): bool => $item->isBundleChild());

        $coversWholeOrder = $legacy || (
            ! $hasBundleChildren
            && $order->items->every(
                fn (OrderItem $item): bool => $return->items
                    ->where('order_item_id', $item->id)
                    ->whereNull('bundle_child_product_id')
                    ->sum('quantity') >= $item->quantity,
            )
        );

        if ($coversWholeOrder) {
            return $this->fulfillment->refundAndClose($order, $cents, 'return-full-'.$return->id, $return);
        }

        return $this->fulfillment->refundReturnedItems($order, $return, $cents, 'return-items-'.$return->id);
    }

    public function refundPartial(OrderReturn $return, User $actor, string $amount, string $reason): OrderReturn
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'refund_reason' => __('Give a reason for the partial refund.'),
            ]);
        }

        DB::transaction(function () use ($return, $actor, $amount, $reason): void {
            $this->lock($return);
            $this->assertRefundable($return);

            $cents = $this->calculator->toCents($amount);
            $maxCents = min(
                RefundSummary::refundableCents($return->order),
                $this->calculator->toCents((string) ($return->expected_refund_amount ?? $return->order->amount)),
            );

            if ($cents < 1 || $cents > $maxCents) {
                throw ValidationException::withMessages([
                    'refund_amount' => __('The refund amount is invalid.'),
                ]);
            }

            $result = $this->fulfillment->refund($return->order, $cents, 'return-partial-'.$return->id, $return);

            // Partial compensation keeps the Heritage number. Restore Allocated if
            // the piece was marked Returning for this RMA; never releaseForOrder.
            if ($return->includesFoundingRacket()) {
                $this->registrar->restoreAllocatedForOrder($return->order);
            }

            $from = $return->status;
            $return->fill([
                'status' => ReturnStatus::PartiallyRefunded,
                'refund_amount' => number_format($result['amount_cents'] / 100, 2, '.', ''),
                'refund_reason' => $reason,
                'stripe_refund_id' => $result['stripe_refund_id'],
                'resolved_at' => now(),
            ])->save();

            $this->recordEvent($return, $from, ReturnStatus::PartiallyRefunded, $actor, $reason);
        });

        SendReturnCustomerMail::dispatch($return->refresh(), 'r4');
        $this->notifyBuyer($return, 'Return refunded', 'Your return has been refunded.');

        return $return->refresh();
    }

    public function decline(OrderReturn $return, User $actor, string $reason): OrderReturn
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'refund_reason' => __('Give a reason for the rejection.'),
            ]);
        }

        if ($return->status->isTerminal()) {
            throw ValidationException::withMessages([
                'return' => __('This return is already completed.'),
            ]);
        }

        $updated = $this->transition(
            $return,
            ReturnStatus::Declined,
            $actor,
            $reason,
            restoreRegister: true,
        );

        $updated->fill([
            'refund_reason' => $reason,
            'resolved_at' => now(),
        ])->save();

        SendReturnCustomerMail::dispatch($updated->refresh(), 'r4');

        return $updated->refresh();
    }

    public function addNote(OrderReturn $return, User $actor, string $note): OrderReturn
    {
        $note = trim($note);

        if ($note === '') {
            throw ValidationException::withMessages([
                'note' => __('Add a note.'),
            ]);
        }

        $this->recordEvent($return, $return->status, $return->status, $actor, $note);

        return $return->refresh();
    }

    /**
     * The customer calls off an order that has not been shipped: the whole amount
     * goes back through Stripe, the stock and numbers go back on sale, and the
     * customer and the team are told by email.
     *
     * The cancellation is claimed on the order first, so a double click sends one
     * set of emails. A claim that was left behind by a crash can be taken over; the
     * Stripe idempotency key keeps the money from going back twice.
     *
     * @throws ApiErrorException
     */
    public function cancelOrderBeforeShipping(Order $order, User $actor): Order
    {
        if (! $this->eligibility->canCancel($order)) {
            throw ValidationException::withMessages([
                'order' => __('This order can no longer be cancelled.'),
            ]);
        }

        // Refunding takes the numbers off the lines, so they are kept here.
        $editions = $order->items()->whereNotNull('edition_number')->pluck('edition_number', 'id');

        $claimed = Order::query()
            ->whereKey($order->id)
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Processing])
            ->whereNull('shipped_at')
            ->where(fn ($query) => $query
                ->whereNull('customer_cancelled_at')
                ->orWhere('customer_cancelled_at', '<', now()->subMinutes(5)))
            ->update([
                'customer_cancelled_at' => now(),
                'customer_cancelled_editions' => $editions->isEmpty() ? null : $editions->toJson(),
            ]);

        if ($claimed === 0) {
            // Either another request is cancelling it, or it was shipped a moment ago.
            if ($order->refresh()->customer_cancelled_at === null) {
                throw ValidationException::withMessages([
                    'order' => __('This order can no longer be cancelled.'),
                ]);
            }

            return $order;
        }

        try {
            $cancelled = $this->fulfillment->refund($order->refresh(), null, 'order-cancel-'.$order->id)['order'];
        } catch (Throwable $exception) {
            Order::query()
                ->whereKey($order->id)
                ->where('status', '!=', OrderStatus::Refunded)
                ->update(['customer_cancelled_at' => null, 'customer_cancelled_editions' => null]);

            throw $exception;
        }

        OrderStatusEvent::query()
            ->where('order_id', $cancelled->id)
            ->where('status', OrderStatus::Refunded)
            ->update(['message' => 'Cancelled by the customer. The payment was refunded.', 'user_id' => $actor->id]);

        $cancelled = $cancelled->refresh();

        SendOrderCancelledBuyerMail::dispatch($cancelled);
        SendOrderCancelledAdminMail::dispatch($cancelled);

        if ($cancelled->user_id !== null) {
            notify_user(
                $cancelled->user_id,
                NotificationType::Order,
                'Order cancelled',
                'Your order has been cancelled and refunded.',
                [
                    'link_url' => route('member.orders.show', [
                        'locale' => $cancelled->locale ?? config('app.locale'),
                        'order' => $cancelled->id,
                    ]),
                    'link_label' => 'View order',
                ],
            );
        }

        return $cancelled;
    }

    private function assertRefundable(OrderReturn $return): void
    {
        if (! in_array($return->status, [ReturnStatus::InTransit, ReturnStatus::Received], true)) {
            throw ValidationException::withMessages([
                'return' => __('Refund is only possible after tracking or receipt.'),
            ]);
        }
    }

    private function transition(
        OrderReturn $return,
        ReturnStatus $to,
        ?User $actor,
        string $note,
        bool $restoreRegister = false,
    ): OrderReturn {
        $from = $return->status;
        $return->fill([
            'status' => $to,
            'resolved_at' => $to->isTerminal() ? now() : $return->resolved_at,
        ])->save();

        $this->recordEvent($return, $from, $to, $actor, $note);

        if ($restoreRegister && $return->includesFoundingRacket()) {
            $this->registrar->restoreAllocatedForOrder($return->order);
        }

        return $return->refresh();
    }

    private function notifyBuyer(OrderReturn $return, string $title, string $message): void
    {
        $userId = $return->user_id ?? $return->order?->user_id;

        if ($userId === null) {
            return;
        }

        $locale = $return->order?->locale ?? config('app.locale');

        notify_user(
            $userId,
            NotificationType::Order,
            $title,
            $message,
            [
                'link_url' => route('member.returns.show', [
                    'locale' => $locale,
                    'orderReturn' => $return->id,
                ]),
                'link_label' => 'View return',
            ],
        );
    }

    private function recordEvent(
        OrderReturn $return,
        ?ReturnStatus $from,
        ReturnStatus $to,
        ?User $actor,
        ?string $note,
    ): void {
        ReturnEvent::query()->create([
            'order_return_id' => $return->id,
            'user_id' => $actor?->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
        ]);
    }

    private function nextNumber(): string
    {
        $prefix = (string) config('maison.returns.number_prefix');
        $latest = OrderReturn::query()
            ->where('number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('number');

        $sequence = 1;

        if (is_string($latest) && preg_match('/(\d+)$/', $latest, $matches) === 1) {
            $sequence = ((int) $matches[1]) + 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
