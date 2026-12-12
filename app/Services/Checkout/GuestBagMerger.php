<?php

namespace App\Services\Checkout;

use App\Enums\EditionPieceStatus;
use App\Models\CartItem;
use App\Models\EditionPiece;
use App\Models\GuestCart;
use App\Models\User;
use App\Services\Edition\EditionAllocator;
use Illuminate\Support\Facades\DB;

/**
 * Moves what a visitor put in a guest bag into their account when they log in or
 * register, numbers and holds included, and closes the guest bag.
 */
class GuestBagMerger
{
    public function __construct(
        private EditionAllocator $allocator,
        private CartAvailability $availability,
    ) {}

    /**
     * A member's bag takes over the guest bag. A line the member already has stays
     * theirs (stock lines add up, up to what one line may hold); a number the guest
     * held becomes the member's with the same hold time left.
     */
    public function merge(GuestCart $guest, User $user): void
    {
        DB::transaction(function () use ($guest, $user): void {
            $locked = GuestCart::query()->whereKey($guest->id)->lockForUpdate()->first();

            if ($locked === null) {
                return;
            }

            $this->allocator->releaseExpiredHolds();

            foreach ($locked->cartItems()->with('product')->get() as $line) {
                $this->moveLine($line, $user);
            }

            // Numbers held for a line that went with the bag stay held, now for the
            // member. A number an unpaid order has taken over stays with that order.
            EditionPiece::query()
                ->where('reserved_by_guest_cart_id', $locked->id)
                ->where('status', EditionPieceStatus::Reserved)
                ->whereNull('order_id')
                ->update(['reserved_by_guest_cart_id' => null, 'reserved_by_user_id' => $user->id]);

            $gift = $locked->cartGift;

            if ($gift !== null) {
                if ($user->cartGift()->doesntExist()) {
                    $gift->forceFill(['user_id' => $user->id, 'guest_cart_id' => null])->save();
                } else {
                    $gift->delete();
                }
            }

            $this->closeIfFinished($locked);
        });
    }

    /**
     * Throws a guest bag away: its numbers go back on sale. Used for a bag that
     * cannot become a member's (staff) and for expired bags.
     */
    public function discard(GuestCart $guest): void
    {
        DB::transaction(function () use ($guest): void {
            $locked = GuestCart::query()->whereKey($guest->id)->lockForUpdate()->first();

            if ($locked === null) {
                return;
            }

            $pieceIds = EditionPiece::query()
                ->where('reserved_by_guest_cart_id', $locked->id)
                ->where('status', EditionPieceStatus::Reserved)
                ->whereNull('order_id')
                ->pluck('id');

            foreach ($pieceIds as $pieceId) {
                $this->allocator->releaseHoldOf($locked, (int) $pieceId);
            }

            $locked->cartItems()->delete();
            $locked->cartGift()->delete();

            $this->closeIfFinished($locked);
        });
    }

    private function moveLine(CartItem $line, User $user): void
    {
        $same = $user->cartItems()
            ->where('product_id', $line->product_id)
            ->where('line_key', $line->line_key)
            ->first();

        if ($same === null) {
            $line->forceFill(['guest_cart_id' => null, 'user_id' => $user->id])->save();

            return;
        }

        if ($line->edition_piece_id === null && $line->product !== null) {
            $same->update([
                'quantity' => min($same->quantity + $line->quantity, max(1, $this->availability->maxQuantity($line->product))),
            ]);
        }

        $line->delete();
    }

    /**
     * The guest bag goes once nothing depends on it. An unpaid order still points
     * at it (its numbers are held through it), so it stays until that order ends.
     */
    private function closeIfFinished(GuestCart $guest): void
    {
        if ($guest->orders()->exists()) {
            return;
        }

        $guest->delete();
    }
}
