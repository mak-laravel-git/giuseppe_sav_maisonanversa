<?php

namespace App\Support;

use App\Models\OrderReturn;
use App\Models\ReturnItem;

/**
 * The items a return is about, as the return pages list them.
 */
class ReturnLines
{
    /**
     * @return list<array{name: string, quantity: int, unit_price: string, amount: string, edition_number: string|null}>
     */
    public static function for(OrderReturn $return): array
    {
        $return->loadMissing('items.product', 'items.editionPiece', 'items.orderItem.product');

        return $return->items
            ->map(fn (ReturnItem $item): array => [
                'name' => $item->orderItem?->displayName() ?? $item->product?->translated('name') ?? __('Product'),
                'quantity' => $item->quantity,
                'unit_price' => Money::format((string) $item->unit_amount).__(' €'),
                'amount' => Money::format(number_format((float) $item->unit_amount * $item->quantity, 2, '.', '')).__(' €'),
                'edition_number' => $item->editionPiece?->edition_number,
                'bundle_contents' => $item->orderItem?->bundleComposition() ?? [],
            ])
            ->values()
            ->all();
    }
}
