<?php

namespace App\Services\FoundingCircle;

use App\Models\FoundingCircleRegisterEntry;
use App\Models\Product;
use App\Services\Edition\EditionInventory;
use App\Support\FoundingCircleRegisterPresenter;

/**
 * The one live count for the menu, homepage, opening, product page and register.
 * Read on every request so a payment or refund shows at once. The full 100-place
 * ledger is built separately so the logged-in "YOU" row stays private.
 */
class FoundingCircleRegisterSnapshot
{
    public function __construct(
        private EditionInventory $inventory,
        private FoundingCirclePlaces $places,
        private FoundingCircleRegisterPresenter $presenter,
    ) {}

    /**
     * Taken and remaining always add up to the places in total.
     *
     * @return array{
     *     taken_count: int,
     *     remaining_count: int,
     *     places_total: int,
     *     latest_entry: array{number: string, label: string}|null
     * }
     */
    public function share(): array
    {
        $product = Product::founding();
        $total = $this->places->total($product);
        $taken = $this->places->takenNumbers($product)->count();

        $latest = FoundingCircleRegisterEntry::query()
            ->with('user')
            ->whereNotNull('edition_number')
            ->latest('joined_at')
            ->first();

        return [
            'taken_count' => $taken,
            'remaining_count' => max(0, $total - $taken),
            'places_total' => $total,
            'latest_entry' => $latest !== null ? $this->presenter->latestEntry($latest) : null,
        ];
    }

    public function bust(): void
    {
        $product = Product::founding();

        if ($product !== null) {
            $this->inventory->bust($product);
        }
    }
}
