<?php

namespace App\Services\Checkout;

use App\Enums\EditionPieceStatus;
use App\Models\EditionPiece;
use App\Models\Order;
use App\Models\OrderItem;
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
