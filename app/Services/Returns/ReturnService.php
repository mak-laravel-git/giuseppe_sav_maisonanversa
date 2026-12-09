<?php

namespace App\Services\Returns;

use App\Enums\NotificationType;
use App\Enums\PaymentStatus;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Jobs\Returns\SendReturnAdminRequestMail;
use App\Jobs\Returns\SendReturnCustomerMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\ReturnEvent;
use App\Models\ReturnItem;
use App\Models\ReturnPhoto;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\FoundingCircle\FoundingCircleRegistrar;
use App\Support\ReturnRefundCalculator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
     * @param  array<int|string, int|string>  $items  Order item id => units to return. Empty returns everything still open.
     */
    public function request(
        Order $order,
        ?User $actor,
        ?ReturnReason $reason,
        ?string $comment,
        bool $confirmed,
        array $photos = [],
        array $items = [],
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

        $selection = $this->selection($order, $items);

        $return = DB::transaction(function () use ($order, $actor, $reason, $comment, $photos, $selection): OrderReturn {
            $requestedAt = now();
            $amount = $this->calculator->expectedAmount(
                $order,
                $selection['lines']->map(fn (array $line): array => [
                    'unit_amount' => $line['item']->unit_amount,
                    'quantity' => $line['quantity'],
                ]),
                wholeOrder: $selection['whole'],
            );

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

            foreach (array_values($photos) as $index => $photo) {
                $path = $photo->store('returns/'.$return->id, 'public');
                ReturnPhoto::query()->create([
                    'order_return_id' => $return->id,
                    'path' => $path,
                    'sort_order' => $index,
                ]);
            }

            // Store Dutch source keys; translate on display so locale switches stay correct.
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
     * Which units come back. Nothing chosen means everything still open. Whole is
     * true only when that is every unit the order ever had, which is the one case
     * where the refund is the order's own amount rather than the sum of its lines.
     *
     * @param  array<int|string, int|string>  $items  Order item id => units.
     * @return array{lines: Collection<int, array{item: OrderItem, quantity: int}>, whole: bool}
     *
     * @throws ValidationException
     */
    private function selection(Order $order, array $items): array
    {
        $remaining = $this->eligibility->returnableQuantities($order);
        $orderItems = $order->items()->get()->keyBy('id');

        if ($items === []) {
            $items = array_filter($remaining, fn (int $left): bool => $left > 0);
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

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => __('Choose the items you want to return.'),
            ]);
        }

        $whole = $orderItems->every(
            fn (OrderItem $item): bool => $lines->contains(
                fn (array $line): bool => $line['item']->id === $item->id
                    && $line['quantity'] === $item->quantity,
            ),
        );

        return ['lines' => $lines, 'whole' => $whole];
    }

    public function addTracking(OrderReturn $return, ?User $actor, string $carrier, string $trackingNumber): OrderReturn
    {
        if (! in_array($return->status, [ReturnStatus::Requested, ReturnStatus::InTransit], true)) {
            throw ValidationException::withMessages([
                'tracking' => __('Tracking can no longer be added.'),
            ]);
        }

        $from = $return->status;

        $return->fill([
            'carrier' => $carrier,
            'tracking_number' => $trackingNumber,
            'status' => ReturnStatus::InTransit,
        ])->save();

        $this->recordEvent($return, $from, ReturnStatus::InTransit, $actor, 'Tracking number added.');

        return $return->refresh();
    }

    public function cancel(OrderReturn $return, ?User $actor, ?string $note = null): OrderReturn
    {
        if ($return->status !== ReturnStatus::Requested) {
            throw ValidationException::withMessages([
                'return' => __('This return can no longer be cancelled.'),
            ]);
        }

        return $this->transition(
            $return,
            ReturnStatus::Cancelled,
            $actor,
            $note ?? 'Return cancelled.',
            restoreRegister: true,
        );
    }

    public function markReceived(OrderReturn $return, User $actor): OrderReturn
    {
        if (! in_array($return->status, [ReturnStatus::Requested, ReturnStatus::InTransit], true)) {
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

    public function refundFull(OrderReturn $return, User $actor): OrderReturn
    {
        $this->assertRefundable($return);

        $result = $this->refundReturnedItems($return);

        $from = $return->status;
        $return->fill([
            'status' => ReturnStatus::Refunded,
            'refund_amount' => $return->expected_refund_amount ?? $return->order->amount,
            'stripe_refund_id' => $result['stripe_refund_id'],
            'resolved_at' => now(),
        ])->save();

        $this->recordEvent($return, $from, ReturnStatus::Refunded, $actor, 'Full refund completed.');
        SendReturnCustomerMail::dispatch($return->refresh(), 'r3');
        $this->notifyBuyer($return, 'Return refunded', 'Your return has been refunded.');

        return $return->refresh();
    }

    /**
     * A return of the whole order is refunded in full as it always was. A return of
     * some of the items refunds just their money and puts just those items back.
     *
     * @return array{order: Order, stripe_refund_id: string|null}
     */
    private function refundReturnedItems(OrderReturn $return): array
    {
        $order = $return->order->loadMissing('items');
        $return->loadMissing('items');

        // A return made before items were recorded was always the whole order.
        $legacy = $return->items->contains(fn ($item): bool => $item->order_item_id === null);

        $coversWholeOrder = $legacy || $order->items->every(
            fn (OrderItem $item): bool => $return->items
                ->where('order_item_id', $item->id)
                ->sum('quantity') >= $item->quantity,
        );

        if ($coversWholeOrder) {
            return $this->fulfillment->refund($order, null, 'return-full-'.$return->id);
        }

        $cents = $this->calculator->toCents((string) ($return->expected_refund_amount ?? $return->items->sum(
            fn ($item): float => (float) $item->unit_amount * $item->quantity,
        )));

        return $this->fulfillment->refundReturnedItems($order, $return, $cents, 'return-items-'.$return->id);
    }

    public function refundPartial(OrderReturn $return, User $actor, string $amount, string $reason): OrderReturn
    {
        $this->assertRefundable($return);

        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'refund_reason' => __('Give a reason for the partial refund.'),
            ]);
        }

        $cents = $this->calculator->toCents($amount);
        $maxCents = $this->calculator->toCents((string) ($return->expected_refund_amount ?? $return->order->amount));

        if ($cents < 1 || $cents > $maxCents) {
            throw ValidationException::withMessages([
                'refund_amount' => __('The refund amount is invalid.'),
            ]);
        }

        $result = $this->fulfillment->refund(
            $return->order,
            $cents,
            'return-partial-'.$return->id.'-'.$cents,
        );

        // Partial compensation keeps the Heritage number. Restore Allocated if
        // the piece was marked Returning for this RMA; never releaseForOrder.
        if ($return->includesFoundingRacket()) {
            $this->registrar->restoreAllocatedForOrder($return->order);
        }

        $order = $return->order->loadMissing('latestPayment');

        if ($order->latestPayment !== null) {
            $order->latestPayment->fill([
                'status' => PaymentStatus::PartiallyRefunded,
            ])->save();
        }

        $from = $return->status;
        $return->fill([
            'status' => ReturnStatus::PartiallyRefunded,
            'refund_amount' => number_format($cents / 100, 2, '.', ''),
            'refund_reason' => $reason,
            'stripe_refund_id' => $result['stripe_refund_id'],
            'resolved_at' => now(),
        ])->save();

        $this->recordEvent($return, $from, ReturnStatus::PartiallyRefunded, $actor, $reason);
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

    public function cancelOrderBeforeShipping(Order $order, User $actor): Order
    {
        if (! $this->eligibility->canCancel($order)) {
            throw ValidationException::withMessages([
                'order' => __('This order can no longer be cancelled.'),
            ]);
        }

        return $this->fulfillment->refund($order, null, 'order-cancel-'.$order->id)['order'];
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
