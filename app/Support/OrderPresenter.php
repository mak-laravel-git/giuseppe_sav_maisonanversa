<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnItem;
use App\Services\Returns\ReturnEligibility;

class OrderPresenter
{
    public function __construct(private ReturnEligibility $eligibility) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Order $order): array
    {
        $order->loadMissing(['product', 'latestPayment', 'items.product']);

        $amount = Money::display((string) $order->amount);
        $name = $order->product?->translated('name') ?? __('Product');
        $number = $order->edition_number !== null
            ? str_pad((string) $order->edition_number, 3, '0', STR_PAD_LEFT)
            : null;

        $label = $number !== null
            ? __(':product — Nº :number', ['product' => $name, 'number' => $number])
            : $name;

        // A group order is named after its main product and says how many more.
        if ($order->items->count() > 1) {
            $label = __(':product + :count more', ['product' => $label, 'count' => $order->items->count() - 1]);
        }

        return [
            'id' => (string) $order->id,
            'reference' => $order->reference(),
            'label' => $label,
            'items' => $order->items->map(fn (OrderItem $item): array => [
                'name' => $item->displayName(),
                'sku' => $item->displaySku(),
                'qty' => (int) $item->quantity,
                'edition_number' => $item->edition_number !== null
                    ? str_pad((string) $item->edition_number, 3, '0', STR_PAD_LEFT)
                    : null,
                'bundle_contents' => $item->bundleComposition(),
            ])->values()->all(),
            'date' => $order->created_at?->toDateString() ?? '',
            'amount' => $amount,
            'status' => $this->displayStatusLabel($order),
            'status_key' => $order->status->value,
            'method' => __('Stripe'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Order $order): array
    {
        $order->loadMissing(['product', 'statusEvents', 'latestPayment', 'items.product', 'items.editionPiece', 'items.returnItems.orderReturn', 'items.returnItems.editionPiece']);

        $summary = $this->summary($order);
        $amount = $summary['amount'];
        $name = $order->product?->translated('name') ?? __('Product');
        $number = $order->edition_number !== null
            ? str_pad((string) $order->edition_number, 3, '0', STR_PAD_LEFT)
            : __('—');

        $editionSummary = $order->edition_number !== null
            ? __(':product — Nº :number', [
                'product' => $name,
                'number' => $number,
            ])
            : $name;

        $shipping = $order->shippingAddress();
        $payment = $order->latestPayment;

        return [
            ...$summary,
            'summary' => $editionSummary,
            'edition_number' => $order->edition_number,
            'items' => $this->items($order),
            'billing' => [
                'name' => $order->name,
                'email' => $order->email,
                'phone' => $order->phone ?: __('—'),
            ],
            'shipping' => [
                'line1' => $shipping['line1'] !== '' ? $shipping['line1'] : __('—'),
                'line2' => $shipping['line2'] ?: null,
                'city' => $shipping['city'] !== '' ? $shipping['city'] : __('—'),
                'postal_code' => $shipping['postal_code'] !== '' ? $shipping['postal_code'] : __('—'),
                'country' => $shipping['country'] !== '' ? $shipping['country'] : __('—'),
            ],
            'gift' => [
                'is_gift' => (bool) $order->gift_wrap,
                'message' => filled($order->gift_message) ? (string) $order->gift_message : null,
            ],
            'payment' => $payment === null ? null : [
                'id' => (string) $payment->id,
                'status' => RefundSummary::orderLabel($order) ?? $this->paymentStatusLabel($payment->status),
                'refunded' => ($refundedCents = RefundSummary::refundedCents($order)) > 0
                    ? Money::displayCents($refundedCents)
                    : null,
                'status_key' => $payment->status->value,
                'provider' => $payment->provider,
                'stripe_checkout_session_id' => $payment->stripe_checkout_session_id,
                'stripe_payment_intent_id' => $payment->stripe_payment_intent_id,
                'amount' => Money::display((string) $payment->amount),
            ],
            'tracking' => $order->tracking(),
            'tracking_details' => [
                'carrier' => (string) ($order->carrier ?? ''),
                'tracking_number' => (string) ($order->tracking_number ?? ''),
                'tracking_url' => (string) ($order->tracking_url ?? ''),
            ],
            'is_shipped' => $order->isShipped(),
            'delivered_on' => $order->delivered_on?->toDateString(),
            'cancellation' => $order->wasCancelledByCustomer() ? [
                'at' => $order->customer_cancelled_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                'amount' => $amount,
                'editions' => collect($order->customer_cancelled_editions ?? [])
                    ->map(fn ($number): string => str_pad((string) $number, 3, '0', STR_PAD_LEFT))
                    ->values()
                    ->all(),
            ] : null,
            'timeline' => $this->timeline($order),
            'events' => $order->statusEvents
                ->map(fn ($event) => [
                    'id' => (string) $event->id,
                    'status' => $event->status === OrderStatus::Refunded
                        ? (RefundSummary::orderLabel($order) ?? $this->statusLabel($event->status))
                        : $this->statusLabel($event->status),
                    'status_key' => $event->status->value,
                    'message' => $event->message !== null && $event->message !== ''
                        ? __($event->message)
                        : null,
                    'at' => $event->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '',
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Every line of the order with its price and what has become of it: how many
     * are still to return and the history of each return made for it.
     *
     * @return list<array<string, mixed>>
     */
    private function items(Order $order): array
    {
        $returnable = $this->eligibility->returnableQuantities($order);
        $returnableChildren = $this->eligibility->returnableBundleChildren($order);

        return $order->items
            ->map(function (OrderItem $item) use ($returnable, $returnableChildren): array {
                $history = $item->returnItems
                    ->sortBy('id')
                    ->map(fn (ReturnItem $line): array => $this->historyLine($line))
                    ->values()
                    ->all();

                $number = $item->edition_number !== null
                    ? str_pad((string) $item->edition_number, 3, '0', STR_PAD_LEFT)
                    : null;

                $snapshot = is_array($item->bundle_snapshot) ? $item->bundle_snapshot : [];
                $bundleChildren = [];

                foreach ($snapshot as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $productId = (int) ($row['product_id'] ?? 0);
                    $variantId = isset($row['product_variant_id']) ? (int) $row['product_variant_id'] : 0;
                    $perSet = max(0, (int) ($row['quantity'] ?? 0));
                    $name = trim((string) ($row['name'] ?? ''));

                    if ($productId < 1 || $perSet < 1 || $name === '') {
                        continue;
                    }

                    $key = $this->eligibility->bundleChildKey(
                        $item->id,
                        $productId,
                        $variantId > 0 ? $variantId : null,
                    );

                    $bundleChildren[] = [
                        'key' => $productId.':'.$variantId,
                        'name' => $name,
                        'quantity_per_set' => $perSet,
                        'returnable_quantity' => $returnableChildren[$key] ?? 0,
                    ];
                }

                return [
                    'id' => $item->id,
                    'name' => $item->displayName(),
                    'sku' => $item->displaySku(),
                    'qty' => $item->quantity,
                    'unit_price' => Money::display((string) $item->unit_amount),
                    'unit_amount' => (string) $item->unit_amount,
                    'price' => Money::display(number_format((float) $item->unit_amount * $item->quantity, 2, '.', '')),
                    'edition_number' => $number,
                    'vat_amount' => $item->vat_amount === null ? null : Money::display((string) $item->vat_amount),
                    'vat_rate' => $item->vat_rate === null ? null : (string) $item->vat_rate,
                    'bundle_contents' => $item->bundleComposition(),
                    'bundle_children' => $bundleChildren,
                    'returnable_quantity' => $returnable[$item->id] ?? 0,
                    'returns' => $history,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function historyLine(ReturnItem $line): array
    {
        $return = $line->orderReturn;
        $refunded = in_array($return?->status, [ReturnStatus::Refunded], true);

        return [
            'return_id' => $return?->id,
            'number' => $return?->number,
            'status_key' => $return?->status->value,
            'status' => $return !== null ? RefundSummary::returnStatusLabel($return) : null,
            'quantity' => $line->quantity,
            'amount' => Money::display(number_format((float) $line->unit_amount * $line->quantity, 2, '.', '')),
            'edition_number' => $line->editionPiece?->edition_number,
            'bundle_child_name' => $line->bundle_child_name,
            'requested_at' => $return?->requested_at?->timezone(config('app.timezone'))->format('Y-m-d'),
            'back_in_stock' => $refunded,
        ];
    }

    /**
     * @return list<array{label: string, at: string, done: bool, status_key: string}>
     */
    public function timeline(Order $order): array
    {
        $status = $order->status;

        $stages = [
            [
                'key' => OrderStatus::Paid,
                'label' => __('Paid'),
                'at' => $order->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '',
            ],
            [
                'key' => OrderStatus::Processing,
                'label' => __('Processing'),
                'at' => $order->processing_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '',
            ],
            [
                'key' => OrderStatus::Shipped,
                'label' => __('Shipped'),
                'at' => $order->shipped_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '',
            ],
            [
                'key' => OrderStatus::Delivered,
                'label' => __('Delivered'),
                'at' => $order->delivered_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '',
            ],
        ];

        $rank = match ($status) {
            OrderStatus::Paid => 0,
            OrderStatus::Processing => 1,
            OrderStatus::Shipped => 2,
            OrderStatus::Delivered => 3,
            default => $status->isFulfillment() ? 0 : -1,
        };

        return array_map(
            function (array $stage, int $index) use ($rank): array {
                return [
                    'label' => $stage['label'],
                    'at' => $stage['at'],
                    'done' => $rank >= $index,
                    'status_key' => $stage['key']->value,
                ];
            },
            $stages,
            array_keys($stages),
        );
    }

    public function statusLabel(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::Incomplete => __('Processing'),
            OrderStatus::Paid => __('Paid'),
            OrderStatus::Processing => __('Processing'),
            OrderStatus::Canceled => __('Canceled'),
            OrderStatus::Failed => __('Failed'),
            OrderStatus::Shipped => __('Shipped'),
            OrderStatus::Delivered => __('Delivered'),
            OrderStatus::Refunded => __('Refunded'),
        };
    }

    public function paymentStatusLabel(PaymentStatus $status): string
    {
        return match ($status) {
            PaymentStatus::Pending => __('Payment pending'),
            PaymentStatus::Paid => __('Paid'),
            PaymentStatus::Failed => __('Payment failed'),
            PaymentStatus::Canceled => __('Payment canceled'),
            PaymentStatus::PartiallyRefunded => __('Partially refunded'),
            PaymentStatus::Refunded => __('Refunded'),
        };
    }

    /**
     * Order status stays delivered/shipped after a partial refund; the badge
     * still says how much went back, so admin and member see the same.
     */
    private function displayStatusLabel(Order $order): string
    {
        $partly = RefundSummary::orderLabel($order);

        if ($partly !== null) {
            return $partly;
        }

        if ($order->latestPayment?->status === PaymentStatus::PartiallyRefunded) {
            return RefundSummary::refundedCents($order) > 0 ? __('Refunded') : __('Partially refunded');
        }

        if ($order->wasCancelledByCustomer()) {
            return __('Canceled').' · '.__('Refunded');
        }

        return $this->statusLabel($order->status);
    }
}
