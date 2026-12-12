<?php

namespace App\Services\Checkout;

use App\Enums\EditionPieceStatus;
use App\Enums\ReturnStatus;
use App\Models\EditionPiece;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\ReturnItem;
use App\Services\Edition\BundleStock;
use App\Services\Edition\EditionInventory;
use App\Services\Edition\SimpleStock;
use Illuminate\Support\Facades\DB;

/**
 * The only way an order gives stock or an edition number back: cancel, failed
 * payment, expired session or hold, and refund all come here. Running it again
 * gives nothing back twice.
 */
class OrderInventory
{
    public function __construct(
        private EditionInventory $inventory,
        private SimpleStock $simpleStock,
        private BundleStock $bundleStock,
    ) {}

    public function release(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->first();

            if ($lockedOrder === null) {
                return;
            }

            OrderItem::query()
                ->with('product')
                ->where('order_id', $lockedOrder->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->each(fn (OrderItem $item) => $this->releaseItem($lockedOrder, $item));
        });
    }

    /**
     * Puts back selected children of a set line. Marks the line fully released only
     * when every child unit from the snapshot has been returned across refunds.
     *
     * @param  list<array{product_id: int, variant_id: int|null, quantity: int}>  $children
     */
    public function releaseBundleChildren(Order $order, OrderItem $item, array $children): void
    {
        $locked = OrderItem::query()->with('product')->whereKey($item->id)->lockForUpdate()->first();

        if ($locked === null || $locked->product === null || $children === []) {
            return;
        }

        foreach ($children as $child) {
            $productId = (int) ($child['product_id'] ?? 0);
            $units = max(0, (int) ($child['quantity'] ?? 0));

            if ($productId < 1 || $units < 1) {
                continue;
            }

            $product = Product::query()->find($productId);

            if ($product === null) {
                continue;
            }

            $variantId = isset($child['variant_id']) ? (int) $child['variant_id'] : null;
            $this->simpleStock->release($product, $units, $variantId > 0 ? $variantId : null);
        }

        if ($this->bundleChildrenFullyReturned($locked, $children)) {
            $locked->update(['released_quantity' => $locked->quantity]);
        }
    }

    /**
     * True when prior refunds plus the children released in this call cover the snapshot.
     *
     * @param  list<array{product_id: int, variant_id: int|null, quantity: int}>  $justReleased
     */
    private function bundleChildrenFullyReturned(OrderItem $item, array $justReleased = []): bool
    {
        $snapshot = is_array($item->bundle_snapshot) ? $item->bundle_snapshot : [];

        if ($snapshot === []) {
            return false;
        }

        $needed = [];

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

            $needed[$childId.':'.$variantId] = $perSet * max(0, (int) $item->quantity);
        }

        $claimed = ReturnItem::query()
            ->selectRaw('bundle_child_product_id, bundle_child_variant_id, SUM(quantity) as claimed')
            ->where('order_item_id', $item->id)
            ->whereNotNull('bundle_child_product_id')
            ->whereIn('order_return_id', OrderReturn::query()
                ->select('id')
                ->where('order_id', $item->order_id)
                ->whereIn('status', [
                    ReturnStatus::Refunded->value,
                    ReturnStatus::PartiallyRefunded->value,
                ]))
            ->groupBy('bundle_child_product_id', 'bundle_child_variant_id')
            ->get();

        foreach ($claimed as $row) {
            $key = (int) $row->bundle_child_product_id.':'.((int) ($row->bundle_child_variant_id ?? 0));

            if (isset($needed[$key])) {
                $needed[$key] = max(0, $needed[$key] - (int) $row->claimed);
            }
        }

        foreach ($justReleased as $child) {
            $key = (int) ($child['product_id'] ?? 0).':'.((int) ($child['variant_id'] ?? 0));

            if (isset($needed[$key])) {
                $needed[$key] = max(0, $needed[$key] - max(0, (int) ($child['quantity'] ?? 0)));
            }
        }

        return collect($needed)->every(fn (int $left): bool => $left === 0);
    }

    /**
     * Gives back some units of one line, for a returned item. A numbered piece goes
     * back whole; stock goes back by the units returned, never more than are still
     * out.
     */
    public function releaseUnits(Order $order, OrderItem $item, int $quantity): void
    {
        $locked = OrderItem::query()->with('product')->whereKey($item->id)->lockForUpdate()->first();

        if ($locked === null || $locked->product === null) {
            return;
        }

        if ($locked->product->isLimitedEdition()) {
            $this->releasePiece($order, $locked);

            return;
        }

        $units = min($quantity, $locked->quantity - $locked->released_quantity);

        if ($units < 1) {
            return;
        }

        $this->giveBackStock($locked, $units);
        $locked->increment('released_quantity', $units);
    }

    private function releaseItem(Order $order, OrderItem $item): void
    {
        if ($item->product === null) {
            return;
        }

        if ($item->product->isLimitedEdition()) {
            $this->releasePiece($order, $item);

            return;
        }

        $outstanding = $item->quantity - $item->released_quantity;

        if ($outstanding < 1) {
            return;
        }

        $this->giveBackStock($item, $outstanding);
        $item->update(['released_quantity' => $item->quantity]);
    }

    /**
     * Sets restore children from the frozen snapshot even if the product was later
     * retyped; ordinary stock lines go through SimpleStock.
     */
    private function giveBackStock(OrderItem $item, int $units): void
    {
        $snapshot = is_array($item->bundle_snapshot) ? $item->bundle_snapshot : [];

        if ($snapshot !== []) {
            $this->bundleStock->releaseFromSnapshot($item->product, $snapshot, $units);

            return;
        }

        $this->simpleStock->release($item->product, $units, $item->product_variant_id);
    }

    /**
     * The order's own number hangs on its first item of the order's product; a later
     * item of the same product has a number of its own and never borrows it.
     */
    private function isOwnItem(Order $order, OrderItem $item): bool
    {
        if ((int) $item->product_id !== (int) $order->product_id) {
            return false;
        }

        return (int) $order->items()->where('product_id', $order->product_id)->orderBy('id')->value('id') === (int) $item->id;
    }

    /**
     * Goes by the state of the piece, not by released_quantity, so a closed order
     * that is still stuck on a number can be repaired by releasing it again.
     */
    private function releasePiece(Order $order, OrderItem $item): void
    {
        $pieceId = $item->edition_piece_id ?? ($this->isOwnItem($order, $item) ? $order->edition_piece_id : null);

        if ($pieceId === null) {
            return;
        }

        $piece = EditionPiece::query()->whereKey($pieceId)->lockForUpdate()->first();

        if ($piece === null || ! in_array($piece->status, [
            EditionPieceStatus::Reserved,
            EditionPieceStatus::Allocated,
            EditionPieceStatus::Returning,
        ], true)) {
            return;
        }

        // The number may belong to somebody else's order by now.
        if ($piece->order_id !== null && (int) $piece->order_id !== (int) $order->id) {
            return;
        }

        $piece->fill([
            'status' => EditionPieceStatus::Available,
            'order_id' => null,
            'reserved_by_user_id' => null,
            'reserved_by_guest_cart_id' => null,
            'reserved_until' => null,
            'allocated_at' => null,
        ])->save();

        $item->update([
            'edition_piece_id' => null,
            'edition_number' => null,
            'released_quantity' => $item->quantity,
        ]);

        if ((int) $order->edition_piece_id === (int) $piece->id) {
            $order->forceFill([
                'edition_piece_id' => null,
                'edition_number' => null,
            ])->save();
        }

        $this->inventory->bust($item->product);
    }
}
