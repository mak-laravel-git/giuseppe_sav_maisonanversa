<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\ReturnItem;

/**
 * What was paid and what went back, for an order and for a return. Every page and
 * email reads the amounts here, so they all tell the customer the same.
 */
final class RefundSummary
{
    /** Kept on a return whose amount is lower only because earlier refunds left less. */
    public const ALREADY_REFUNDED = 'Part of this order was already refunded.';

    /**
     * Cents paid back on an order so far. Orders refunded before the amount was
     * recorded on the payment are worked out from their returns.
     */
    public static function refundedCents(Order $order): int
    {
        $recorded = $order->latestPayment?->refunded_amount;

        if ($recorded !== null) {
            return Money::toCents((string) $recorded);
        }

        $refunded = $order->status === OrderStatus::Refunded;

        if (! $refunded && $order->latestPayment?->status !== PaymentStatus::PartiallyRefunded) {
            return 0;
        }

        $total = Money::toCents((string) $order->amount);
        $completed = $order->returns()
            ->with('items')
            ->whereIn('status', [ReturnStatus::Refunded, ReturnStatus::PartiallyRefunded])
            ->get();

        // Closed from the order page or by the customer: all of it went back.
        if ($refunded && ! self::closedByReturns($order, $completed->where('status', ReturnStatus::Refunded)->all())) {
            return $total;
        }

        return min($total, (int) $completed->sum(
            fn (OrderReturn $return): int => Money::toCents((string) ($return->refund_amount ?? '0')),
        ));
    }

    public static function refundableCents(Order $order): int
    {
        return max(0, Money::toCents((string) $order->amount) - self::refundedCents($order));
    }

    /**
     * "Partially refunded – € 450,00 of € 499,00", or null when nothing or
     * everything went back.
     */
    public static function orderLabel(Order $order): ?string
    {
        $refunded = self::refundedCents($order);
        $total = Money::toCents((string) $order->amount);

        if ($refunded < 1 || $refunded >= $total) {
            return null;
        }

        return self::partialLabel($refunded, $total);
    }

    /**
     * Cents the customer paid for what is in a return. Null when only some parts of
     * a set come back: those have no price of their own.
     */
    public static function paidCents(OrderReturn $return): ?int
    {
        $return->loadMissing('items', 'order.items');

        if (self::coversWholeOrder($return)) {
            return max(0, Money::toCents((string) $return->order->amount)
                - (int) config('maison.returns.express_shipping_cents'));
        }

        if ($return->items->contains(fn (ReturnItem $item): bool => $item->isBundleChild())) {
            return null;
        }

        return (int) $return->items->sum(
            fn (ReturnItem $item): int => Money::toCents((string) $item->unit_amount) * $item->quantity,
        );
    }

    /**
     * The amounts of a completed return, ready to show. A deduction is a return
     * paid back for less; a goodwill refund lets the customer keep the item.
     *
     * @return array{kind: 'full'|'deduction'|'goodwill', paid: string|null, deduction: string|null, refunded: string, reason: string|null, label: string|null}|null
     */
    public static function forReturn(OrderReturn $return): ?array
    {
        $goodwill = $return->status === ReturnStatus::PartiallyRefunded;

        if ($return->refund_amount === null || (! $goodwill && $return->status !== ReturnStatus::Refunded)) {
            return null;
        }

        $refunded = Money::toCents((string) $return->refund_amount);
        $paid = self::paidCents($return);

        if ($goodwill) {
            $paid ??= Money::toCents((string) $return->order->amount);

            return [
                'kind' => 'goodwill',
                'paid' => Money::displayCents($paid),
                'deduction' => null,
                'refunded' => Money::displayCents($refunded),
                'reason' => $return->refund_reason,
                'label' => $refunded < $paid ? self::partialLabel($refunded, $paid) : null,
            ];
        }

        if ($paid === null || $refunded >= $paid) {
            return [
                'kind' => 'full',
                'paid' => null,
                'deduction' => null,
                'refunded' => Money::displayCents($refunded),
                'reason' => null,
                'label' => null,
            ];
        }

        return [
            'kind' => 'deduction',
            'paid' => Money::displayCents($paid),
            'deduction' => Money::displayCents($paid - $refunded),
            'refunded' => Money::displayCents($refunded),
            'reason' => $return->deduction_reason === self::ALREADY_REFUNDED
                ? __(self::ALREADY_REFUNDED)
                : $return->deduction_reason,
            'label' => self::partialLabel($refunded, $paid),
        ];
    }

    /**
     * The status of a return as shown to people, translated.
     */
    public static function returnStatusLabel(OrderReturn $return): string
    {
        return self::forReturn($return)['label'] ?? __($return->status->label());
    }

    private static function partialLabel(int $refunded, int $total): string
    {
        return __('Partially refunded – :amount of :total', [
            'amount' => Money::displayCents($refunded),
            'total' => Money::displayCents($total),
        ]);
    }

    private static function coversWholeOrder(OrderReturn $return): bool
    {
        return self::closedByReturns($return->order, [$return]);
    }

    /**
     * Whether these returns together hold every unit of the order. A return made
     * before items were recorded was always the whole order.
     *
     * @param  array<array-key, OrderReturn>  $returns
     */
    private static function closedByReturns(Order $order, array $returns): bool
    {
        if ($returns === []) {
            return false;
        }

        $lines = collect($returns)->flatMap(fn (OrderReturn $return) => $return->items);

        if (collect($returns)->contains(fn (OrderReturn $return): bool => $return->items->isEmpty())
            || $lines->contains(fn (ReturnItem $line): bool => $line->order_item_id === null)) {
            return true;
        }

        return $order->items->every(function (OrderItem $item) use ($lines): bool {
            $ofItem = $lines->where('order_item_id', $item->id);
            $units = $ofItem->reject(fn (ReturnItem $line): bool => $line->isBundleChild())->sum('quantity');

            if ($units >= $item->quantity) {
                return true;
            }

            $parts = collect(is_array($item->bundle_snapshot) ? $item->bundle_snapshot : [])->filter(fn ($part): bool => is_array($part));

            return $parts->isNotEmpty() && $parts->every(fn (array $part): bool => $ofItem
                ->where('bundle_child_product_id', (int) ($part['product_id'] ?? 0))
                ->filter(fn (ReturnItem $line): bool => (int) $line->bundle_child_variant_id === (int) ($part['product_variant_id'] ?? 0))
                ->sum('quantity') >= (int) ($part['quantity'] ?? 0) * $item->quantity);
        });
    }
}
