<?php

namespace App\Services\Checkout;

use App\Contracts\BagOwner;
use App\Models\CartItem;
use App\Services\Edition\EditionAllocator;

/**
 * A number put in the bag is held for the member for a limited time. When that
 * time runs out the number goes back to the register and its line leaves the
 * bag, so a number is never held for longer than the hold time.
 */
class CartHolds
{
    public function __construct(private EditionAllocator $allocator) {}

    /**
     * Removes the lines whose held number is no longer the member's and says which
     * numbers they were. A number an unpaid order has taken over stays held.
     *
     * @return list<string> Labels of the numbers that were let go.
     */
    public function dropLapsed(BagOwner $owner): array
    {
        $numbered = $owner->cartItems()
            ->whereNotNull('edition_piece_id')
            ->with(['editionPiece', 'product'])
            ->get();

        if ($numbered->isEmpty()) {
            return [];
        }

        $this->allocator->releaseExpiredHolds();

        $dropped = [];

        /** @var CartItem $item */
        foreach ($numbered as $item) {
            $piece = $item->editionPiece?->fresh();

            $stillHeld = $piece !== null
                && $piece->isHeldBy($owner)
                && ($piece->reserved_until === null || $piece->reserved_until->isFuture());

            if ($stillHeld) {
                continue;
            }

            $dropped[] = $piece?->edition_number !== null && $item->product !== null
                ? $this->numberLabel($item, (string) $piece->edition_number)
                : (string) $item->product?->translated('name');

            $item->delete();
        }

        return $dropped;
    }

    /**
     * "Nº 027": the sign, then the number padded the way the register shows it.
     */
    public function numberLabel(CartItem $item, string $label): string
    {
        $sequence = $item->product->parseEditionSequence($label);

        return 'Nº '.($sequence > 0 ? $item->product->formatEditionDigits($sequence) : $label);
    }
}
