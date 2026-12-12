<?php

namespace App\Services\Edition;

use App\Contracts\BagOwner;
use App\Enums\EditionPieceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\EditionSoldOutException;
use App\Exceptions\EditionUnavailableException;
use App\Models\CartItem;
use App\Models\CommerceSetting;
use App\Models\EditionPiece;
use App\Models\GuestCart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusEvent;
use App\Models\Payment;
use App\Models\Product;
use App\Services\Checkout\OrderInventory;
use App\Services\Stripe\CheckoutSessionExpirer;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class EditionAllocator
{
    public function __construct(
        private EditionInventory $inventory,
        private CheckoutSessionExpirer $checkoutSessions,
        private OrderInventory $orderInventory,
    ) {}

    /**
     * Holds a number for the member. Browsing the picker holds one number at a
     * time, so by default the member's other browsing holds of the edition are let
     * go, but never a number that sits in their bag or on an order. Putting a
     * number in the bag passes $keepOthers: a bag may hold as many numbers as the
     * member wants.
     */
    public function holdForUser(BagOwner $user, Product $product, int $editionPieceId, bool $keepOthers = false): EditionPiece
    {
        return DB::transaction(function () use ($user, $product, $editionPieceId, $keepOthers): EditionPiece {
            $piece = EditionPiece::query()
                ->whereKey($editionPieceId)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if ($piece === null || $piece->isArchive()) {
                throw new EditionUnavailableException;
            }

            $ownedByUser = $piece->isHeldBy($user);

            if ($piece->status !== EditionPieceStatus::Available && ! $ownedByUser) {
                throw new EditionUnavailableException;
            }

            if (! $keepOthers) {
                $this->releaseBrowsingHolds($user, $product, $piece->id);
            }

            $piece->fill([
                'status' => EditionPieceStatus::Reserved,
                ...$this->holder($user),
                'reserved_until' => $this->reservedUntil(),
            ])->save();

            $this->inventory->bust($product);

            return $piece->refresh();
        });
    }

    public function hold(Order $order, ?int $editionPieceId = null): EditionPiece
    {
        return DB::transaction(function () use ($order, $editionPieceId): EditionPiece {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->edition_piece_id !== null) {
                $existing = EditionPiece::query()
                    ->whereKey($lockedOrder->edition_piece_id)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null && $existing->status !== EditionPieceStatus::Archive) {
                    if ($existing->status === EditionPieceStatus::Available || $existing->status === EditionPieceStatus::Reserved) {
                        $existing->fill([
                            'status' => EditionPieceStatus::Reserved,
                            'order_id' => $lockedOrder->id,
                            ...$this->holder($lockedOrder->bagOwner()),
                            'reserved_until' => $this->paymentReservedUntil(),
                        ])->save();

                        $this->inventory->bust($lockedOrder->product);
                    }

                    return $existing->refresh();
                }
            }

            $piece = $editionPieceId !== null
                ? $this->lockPreferredAvailable($lockedOrder, $editionPieceId)
                : $this->lockLowestAvailable($lockedOrder);

            $this->detachPreviousIncompleteOrder($piece, $lockedOrder);

            $piece->fill([
                'status' => EditionPieceStatus::Reserved,
                'order_id' => $lockedOrder->id,
                ...$this->holder($lockedOrder->bagOwner()),
                'reserved_until' => $this->paymentReservedUntil(),
            ])->save();

            $lockedOrder->forceFill([
                'edition_piece_id' => $piece->id,
            ])->save();

            $this->inventory->bust($lockedOrder->product);

            return $piece->refresh();
        });
    }

    /**
     * Holds a number for a limited edition on an order that is not the order's own
     * product (the order's own is held by hold()). The number is tied to the item
     * so each limited edition in a group order keeps its own.
     */
    public function holdItem(Order $order, OrderItem $item, int $editionPieceId): EditionPiece
    {
        return DB::transaction(function () use ($order, $item, $editionPieceId): EditionPiece {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $piece = EditionPiece::query()
                ->whereKey($editionPieceId)
                ->where('product_id', $item->product_id)
                ->lockForUpdate()
                ->first();

            if ($piece === null || $piece->isArchive()) {
                throw new EditionUnavailableException;
            }

            if ($piece->status !== EditionPieceStatus::Available && ! $piece->isHeldBy($lockedOrder->bagOwner())) {
                throw new EditionUnavailableException;
            }

            $this->detachPreviousIncompleteOrder($piece, $lockedOrder);

            $piece->fill([
                'status' => EditionPieceStatus::Reserved,
                'order_id' => $lockedOrder->id,
                ...$this->holder($lockedOrder->bagOwner()),
                'reserved_until' => $this->paymentReservedUntil(),
            ])->save();

            $item->forceFill(['edition_piece_id' => $piece->id])->save();

            $this->inventory->bust($item->product);

            return $piece->refresh();
        });
    }

    /**
     * Makes the numbers held for the order's other limited editions final once it
     * is paid. A number lost in the meantime is replaced by the lowest free one of
     * that edition, like the order's own.
     */
    public function allocateOtherItems(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $items = OrderItem::query()
                ->with('product')
                ->where('order_id', $order->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // The first item is the order's own number (see allocate()). Every other
            // numbered item, of any edition, keeps and finalises a number of its own.
            $ownItemId = $items->first(fn (OrderItem $item): bool => (int) $item->product_id === (int) $order->product_id)?->id;

            $items
                ->reject(fn (OrderItem $item): bool => $item->id === $ownItemId)
                ->filter(fn (OrderItem $item): bool => $item->product?->isLimitedEdition() === true)
                ->each(fn (OrderItem $item) => $this->allocateItem($order, $item));
        });
    }

    private function allocateItem(Order $order, OrderItem $item): void
    {
        $piece = $item->edition_piece_id === null
            ? null
            : EditionPiece::query()->whereKey($item->edition_piece_id)->lockForUpdate()->first();

        $usable = $piece !== null
            && ! $piece->isArchive()
            && ($piece->order_id === null || (int) $piece->order_id === (int) $order->id)
            && in_array($piece->status, [EditionPieceStatus::Available, EditionPieceStatus::Reserved, EditionPieceStatus::Allocated], true);

        if (! $usable) {
            $piece = EditionPiece::query()
                ->where('product_id', $item->product_id)
                ->where('status', EditionPieceStatus::Available)
                ->orderBy('edition_number')
                ->lockForUpdate()
                ->first();

            if ($piece === null) {
                throw new EditionSoldOutException;
            }
        }

        $piece->fill([
            'status' => EditionPieceStatus::Allocated,
            'order_id' => $order->id,
            'reserved_by_user_id' => null,
            'reserved_by_guest_cart_id' => null,
            'reserved_until' => null,
            'allocated_at' => $piece->allocated_at ?? now(),
        ])->save();

        $item->forceFill([
            'edition_piece_id' => $piece->id,
            'edition_number' => $piece->sequenceNumber(),
        ])->save();

        $this->inventory->bust($item->product);
    }

    public function allocate(Order $order): EditionPiece
    {
        return DB::transaction(function () use ($order): EditionPiece {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->edition_piece_id !== null) {
                $held = EditionPiece::query()
                    ->whereKey($lockedOrder->edition_piece_id)
                    ->lockForUpdate()
                    ->first();

                if ($held !== null && $held->status === EditionPieceStatus::Allocated) {
                    return $held;
                }

                if ($held !== null && $held->status !== EditionPieceStatus::Archive) {
                    return $this->markAllocated($lockedOrder, $held);
                }
            }

            $heldForOrder = EditionPiece::query()
                ->where('order_id', $lockedOrder->id)
                ->where('status', EditionPieceStatus::Reserved)
                ->lockForUpdate()
                ->first();

            if ($heldForOrder !== null) {
                return $this->markAllocated($lockedOrder, $heldForOrder);
            }

            $available = EditionPiece::query()
                ->where('product_id', $lockedOrder->product_id)
                ->where('status', EditionPieceStatus::Available)
                ->orderBy('edition_number')
                ->lockForUpdate()
                ->first();

            if ($available === null) {
                throw new EditionSoldOutException;
            }

            return $this->markAllocated($lockedOrder, $available);
        });
    }

    public function release(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->first();

            if ($lockedOrder === null || $lockedOrder->edition_piece_id === null) {
                return;
            }

            $piece = EditionPiece::query()
                ->whereKey($lockedOrder->edition_piece_id)
                ->lockForUpdate()
                ->first();

            if ($piece === null || $piece->status === EditionPieceStatus::Allocated || $piece->isArchive()) {
                return;
            }

            $this->clearHold($piece);

            $lockedOrder->forceFill([
                'edition_piece_id' => null,
                'edition_number' => null,
            ])->save();

            $this->inventory->bust($lockedOrder->product);
        });
    }

    /**
     * Give back what an order holds after an incomplete cancel, fail or expiry.
     */
    public function releaseOnCancel(Order $order): void
    {
        $this->orderInventory->release($order);
    }

    /**
     * Give back what an order holds after a refund.
     */
    public function releaseOnRefund(Order $order): void
    {
        $this->orderInventory->release($order);
    }

    public function releaseExpiredHolds(): int
    {
        $released = 0;

        EditionPiece::query()
            ->where('status', EditionPieceStatus::Reserved)
            ->whereNotNull('reserved_until')
            ->where('reserved_until', '<', now())
            ->orderBy('id')
            ->each(function (EditionPiece $piece) use (&$released): void {
                DB::transaction(function () use ($piece, &$released): void {
                    $locked = EditionPiece::query()->whereKey($piece->id)->lockForUpdate()->first();

                    if ($locked === null || $locked->status !== EditionPieceStatus::Reserved) {
                        return;
                    }

                    if ($locked->reserved_until === null || $locked->reserved_until->isFuture()) {
                        return;
                    }

                    $this->releaseHeldPiece($locked);
                    $released++;
                });
            });

        return $released;
    }

    /**
     * Gives back a number the member holds from the bag, unless an order already
     * took it over (that order lets go of it itself).
     */
    public function releaseHoldOf(BagOwner $user, int $editionPieceId): void
    {
        DB::transaction(function () use ($user, $editionPieceId): void {
            $piece = EditionPiece::query()->whereKey($editionPieceId)->lockForUpdate()->first();

            if ($piece === null || ! $piece->isHeldBy($user) || $piece->order_id !== null) {
                return;
            }

            $this->clearHold($piece);

            $product = Product::query()->find($piece->product_id);

            if ($product !== null) {
                $this->inventory->bust($product);
            }
        });
    }

    /**
     * Minutes a number stays held. The dashboard's value wins; the config is the
     * fallback for a row that has none.
     */
    public function holdMinutes(): int
    {
        $fromDashboard = (int) CommerceSetting::current()->cart_hold_minutes;

        return max(1, $fromDashboard > 0 ? $fromDashboard : (int) config('maison.checkout.hold_minutes', 15));
    }

    /** How long a number stays held for a customer who put it in the bag. */
    private function reservedUntil(): CarbonInterface
    {
        return now()->addMinutes($this->holdMinutes());
    }

    /**
     * Once the customer goes to pay, the number is held at least as long as the
     * configured payment window, however short the bag's hold time is set, so a
     * payment in progress never loses its number.
     */
    private function paymentReservedUntil(): CarbonInterface
    {
        $paymentMinutes = max(1, (int) config('maison.checkout.hold_minutes', 15));

        return now()->addMinutes(max($this->holdMinutes(), $paymentMinutes));
    }

    /**
     * Lets go of the member's other holds of the edition that were only for looking:
     * a number in their bag or on an order is theirs to keep.
     */
    private function releaseBrowsingHolds(BagOwner $user, Product $product, int $exceptPieceId): void
    {
        $inBag = CartItem::query()
            ->where($user->bagOwnerColumn(), $user->bagOwnerKey())
            ->whereNotNull('edition_piece_id')
            ->pluck('edition_piece_id');

        EditionPiece::query()
            ->where('product_id', $product->id)
            ->where($user->holdColumn(), $user->bagOwnerKey())
            ->where('status', EditionPieceStatus::Reserved)
            ->whereNull('order_id')
            ->whereKeyNot($exceptPieceId)
            ->whereNotIn('id', $inBag)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->each(function (EditionPiece $held): void {
                $this->releaseHeldPiece($held);
            });
    }

    private function releaseHeldPiece(EditionPiece $locked): void
    {
        $orderId = $locked->order_id;
        $productId = $locked->product_id;
        $pieceId = $locked->id;

        $this->clearHold($locked);

        if ($orderId !== null) {
            // The item that held this number lets go of it too.
            OrderItem::query()
                ->where('order_id', $orderId)
                ->where('edition_piece_id', $pieceId)
                ->update([
                    'edition_piece_id' => null,
                    'edition_number' => null,
                    'released_quantity' => DB::raw('quantity'),
                ]);

            /** @var Order|null $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->first();

            if ($lockedOrder !== null && $lockedOrder->status === OrderStatus::Incomplete) {
                $sessionId = $lockedOrder->stripe_checkout_session_id;

                // The whole order is given up, so everything else it holds goes back too.
                if ((int) $lockedOrder->edition_piece_id === (int) $pieceId) {
                    $lockedOrder->forceFill(['edition_piece_id' => null])->save();
                }

                $this->orderInventory->release($lockedOrder);
                $lockedOrder->fill(['status' => OrderStatus::Canceled])->save();

                Payment::query()
                    ->where('order_id', $lockedOrder->id)
                    ->where('status', PaymentStatus::Pending)
                    ->update(['status' => PaymentStatus::Canceled->value]);

                OrderStatusEvent::query()->firstOrCreate(
                    [
                        'order_id' => $lockedOrder->id,
                        'status' => OrderStatus::Canceled,
                    ],
                    [
                        'message' => __('Reservation expired. The edition is available again.'),
                        'user_id' => null,
                    ],
                );

                $this->checkoutSessions->expire(is_string($sessionId) ? $sessionId : null);
            } elseif ($lockedOrder !== null && $lockedOrder->edition_number === null && (int) $lockedOrder->edition_piece_id === (int) $pieceId) {
                $lockedOrder->forceFill(['edition_piece_id' => null])->save();
            }
        }

        if ($productId !== null) {
            $product = Product::query()->find($productId);

            if ($product !== null) {
                $this->inventory->bust($product);
            }
        }
    }

    /**
     * The columns that say who holds a number: a member or a guest bag.
     *
     * @return array{reserved_by_user_id: int|null, reserved_by_guest_cart_id: int|null}
     */
    private function holder(?BagOwner $owner): array
    {
        return [
            'reserved_by_user_id' => $owner?->asUser()?->id,
            'reserved_by_guest_cart_id' => $owner instanceof GuestCart ? $owner->id : null,
        ];
    }

    private function clearHold(EditionPiece $piece): void
    {
        $piece->fill([
            'status' => EditionPieceStatus::Available,
            'order_id' => null,
            'reserved_by_user_id' => null,
            'reserved_by_guest_cart_id' => null,
            'reserved_until' => null,
        ])->save();
    }

    private function detachPreviousIncompleteOrder(EditionPiece $piece, Order $incoming): void
    {
        if ($piece->order_id === null || (int) $piece->order_id === (int) $incoming->id) {
            return;
        }

        /** @var Order|null $previous */
        $previous = Order::query()->whereKey($piece->order_id)->lockForUpdate()->first();

        if ($previous === null) {
            return;
        }

        $sameBuyer = (int) $previous->user_id === (int) $incoming->user_id
            && (int) $previous->guest_cart_id === (int) $incoming->guest_cart_id;

        if (! $sameBuyer || $previous->status !== OrderStatus::Incomplete) {
            throw new EditionUnavailableException;
        }

        $sessionId = $previous->stripe_checkout_session_id;

        // Unlink the number first: the incoming order is about to take it over.
        $previous->forceFill(['edition_piece_id' => null])->save();
        $this->orderInventory->release($previous);
        $previous->fill(['status' => OrderStatus::Canceled])->save();

        Payment::query()
            ->where('order_id', $previous->id)
            ->where('status', PaymentStatus::Pending)
            ->update(['status' => PaymentStatus::Canceled->value]);

        OrderStatusEvent::query()->firstOrCreate(
            [
                'order_id' => $previous->id,
                'status' => OrderStatus::Canceled,
            ],
            [
                'message' => __('Reservation expired. The edition is available again.'),
                'user_id' => null,
            ],
        );

        $this->checkoutSessions->expire(is_string($sessionId) ? $sessionId : null);
    }

    private function lockPreferredAvailable(Order $order, int $editionPieceId): EditionPiece
    {
        $piece = EditionPiece::query()
            ->whereKey($editionPieceId)
            ->where('product_id', $order->product_id)
            ->lockForUpdate()
            ->first();

        if ($piece === null || $piece->isArchive()) {
            throw new EditionUnavailableException;
        }

        if ($piece->status === EditionPieceStatus::Available) {
            return $piece;
        }

        if ($piece->isHeldBy($order->bagOwner())) {
            return $piece;
        }

        throw new EditionUnavailableException;
    }

    private function lockLowestAvailable(Order $order): EditionPiece
    {
        $piece = EditionPiece::query()
            ->where('product_id', $order->product_id)
            ->where('status', EditionPieceStatus::Available)
            ->orderBy('edition_number')
            ->lockForUpdate()
            ->first();

        if ($piece === null) {
            throw new EditionSoldOutException;
        }

        return $piece;
    }

    private function markAllocated(Order $order, EditionPiece $piece): EditionPiece
    {
        $piece->fill([
            'status' => EditionPieceStatus::Allocated,
            'order_id' => $order->id,
            'reserved_by_user_id' => null,
            'reserved_by_guest_cart_id' => null,
            'reserved_until' => null,
            'allocated_at' => now(),
        ])->save();

        $order->forceFill([
            'edition_piece_id' => $piece->id,
            'edition_number' => $piece->sequenceNumber(),
        ])->save();

        $this->inventory->bust($order->product);

        return $piece->refresh();
    }
}
