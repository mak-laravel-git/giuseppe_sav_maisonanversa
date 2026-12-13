<?php

namespace App\Services\Returns;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\ReturnItem;
use App\Support\ReturnWindow;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class ReturnEligibility
{
    /**
     * @return array{
     *     can_cancel: bool,
     *     can_return: bool,
     *     period_ended: bool,
     *     delivery_date: string|null,
     *     request_deadline: string|null,
     *     open_return: array{id: int, number: string, status: string, status_label: string}|null
     * }
     */
    public function forOrder(Order $order): array
    {
        $order->loadMissing('returns');
        $open = $order->returns
            ->first(fn (OrderReturn $return): bool => $return->status->isOpen());

        $canCancel = $this->canCancel($order);
        $deliveryDate = $this->deliveryDate($order);
        $deadline = $this->requestDeadline($order);
        $withinWindow = $deadline !== null && now()->lessThanOrEqualTo($deadline->copy()->endOfDay());
        $shipped = $order->isShipped();
        $returnableLeft = $this->hasReturnableQuantity($order);
        $canReturn = $shipped
            && ! $canCancel
            && $withinWindow
            && $returnableLeft
            && $open === null
            && $order->status !== OrderStatus::Refunded;
        $periodEnded = $shipped
            && ! $canCancel
            && $open === null
            && $deadline !== null
            && ! $withinWindow
            && $order->status !== OrderStatus::Refunded;

        return [
            'can_cancel' => $canCancel,
            'can_return' => $canReturn,
            'period_ended' => $periodEnded,
            'delivery_date' => $deliveryDate?->toDateString(),
            'request_deadline' => $deadline?->toDateString(),
            'open_return' => $open === null ? null : [
                'id' => $open->id,
                'number' => $open->number,
                'status' => $open->status->value,
                'status_label' => $open->status->label(),
            ],
        ];
    }

    public function canCancel(Order $order): bool
    {
        if (! $order->status->isFulfillment()) {
            return false;
        }

        if ($order->status === OrderStatus::Refunded) {
            return false;
        }

        return ! $order->isShipped();
    }

    public function canRequestReturn(Order $order): bool
    {
        return $this->forOrder($order)['can_return'];
    }

    public function deliveryDate(Order $order): ?CarbonInterface
    {
        if ($order->delivered_on !== null) {
            return Carbon::parse($order->delivered_on)->startOfDay();
        }

        if ($order->delivered_at !== null) {
            return $order->delivered_at->copy()->startOfDay();
        }

        if ($order->shipped_at !== null) {
            return $order->shipped_at
                ->copy()
                ->addDays((int) config('maison.returns.delivery_fallback_days'))
                ->startOfDay();
        }

        return null;
    }

    public function requestDeadline(Order $order): ?CarbonInterface
    {
        if ($order->return_deadline_at !== null) {
            return $order->return_deadline_at->copy()->startOfDay();
        }

        $delivery = $this->deliveryDate($order);

        if ($delivery === null) {
            return null;
        }

        // Period starts the day after delivery and lasts withdrawal_days.
        return $delivery
            ->copy()
            ->addDays(ReturnWindow::withdrawalDays())
            ->startOfDay();
    }

    public function hasReturnableQuantity(Order $order): bool
    {
        if (array_sum($this->returnableQuantities($order)) > 0) {
            return true;
        }

        foreach ($this->returnableBundleChildren($order) as $remaining) {
            if ($remaining > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * How many units of each non-set (or whole-set) order line can still be
     * returned. Bundle child claims do not consume the parent line quantity.
     *
     * @return array<int, int> Order item id => units left.
     */
    public function returnableQuantities(Order $order): array
    {
        $claimed = ReturnItem::query()
            ->selectRaw('order_item_id, SUM(quantity) as claimed')
            ->whereNull('bundle_child_product_id')
            ->whereIn('order_return_id', OrderReturn::query()
                ->select('id')
                ->where('order_id', $order->id)
                ->whereIn('status', array_map(
                    fn (ReturnStatus $status): string => $status->value,
                    ReturnStatus::consuming(),
                )))
            ->groupBy('order_item_id')
            ->pluck('claimed', 'order_item_id');

        return $order->items()->get()
            ->mapWithKeys(function (OrderItem $item) use ($claimed): array {
                $snapshot = is_array($item->bundle_snapshot) ? $item->bundle_snapshot : [];

                // Sets are returned by child; line qty is not pickable as a whole unit.
                if ($snapshot !== []) {
                    return [$item->id => 0];
                }

                return [
                    $item->id => max(0, $item->quantity - (int) ($claimed[$item->id] ?? 0)),
                ];
            })
            ->all();
    }

    /**
     * Remaining child units for each set line: key is "orderItemId:productId:variantId".
     *
     * @return array<string, int>
     */
    public function returnableBundleChildren(Order $order): array
    {
        $order->loadMissing('items');
        $remaining = [];

        foreach ($order->items as $item) {
            $snapshot = is_array($item->bundle_snapshot) ? $item->bundle_snapshot : [];

            if ($snapshot === []) {
                continue;
            }

            $sets = max(0, (int) $item->quantity);

            foreach ($snapshot as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $childId = (int) ($row['product_id'] ?? 0);
                $perSet = max(0, (int) ($row['quantity'] ?? 0));
                $variantId = isset($row['product_variant_id']) ? (int) $row['product_variant_id'] : 0;

                if ($childId < 1 || $perSet < 1) {
                    continue;
                }

                $key = $this->bundleChildKey($item->id, $childId, $variantId > 0 ? $variantId : null);
                $remaining[$key] = $perSet * $sets;
            }
        }

        if ($remaining === []) {
            return [];
        }

        $claimed = ReturnItem::query()
            ->selectRaw('order_item_id, bundle_child_product_id, bundle_child_variant_id, SUM(quantity) as claimed')
            ->whereNotNull('bundle_child_product_id')
            ->whereIn('order_return_id', OrderReturn::query()
                ->select('id')
                ->where('order_id', $order->id)
                ->whereIn('status', array_map(
                    fn (ReturnStatus $status): string => $status->value,
                    ReturnStatus::consuming(),
                )))
            ->groupBy('order_item_id', 'bundle_child_product_id', 'bundle_child_variant_id')
            ->get();

        foreach ($claimed as $row) {
            $key = $this->bundleChildKey(
                (int) $row->order_item_id,
                (int) $row->bundle_child_product_id,
                $row->bundle_child_variant_id !== null ? (int) $row->bundle_child_variant_id : null,
            );

            if (isset($remaining[$key])) {
                $remaining[$key] = max(0, $remaining[$key] - (int) $row->claimed);
            }
        }

        return $remaining;
    }

    public function bundleChildKey(int $orderItemId, int $productId, ?int $variantId): string
    {
        return $orderItemId.':'.$productId.':'.($variantId ?? 0);
    }
}
