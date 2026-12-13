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
     * @return list<array{
     *     name: string,
     *     quantity: int,
     *     unit_price: string,
     *     amount: string,
     *     edition_number: string|null,
     *     sku: string|null,
     *     bundle_contents: list<array{name: string, quantity: int, sku: string|null}>,
     *     is_bundle_child: bool
     * }>
     */
    public static function for(OrderReturn $return): array
    {
        $return->loadMissing('items.product', 'items.editionPiece', 'items.orderItem.product');

        return $return->items
            ->map(function (ReturnItem $item): array {
                if ($item->isBundleChild()) {
                    $name = $item->bundle_child_name
                        ?: ($item->orderItem?->displayName() ?? __('Product'));

                    return [
                        'name' => $name,
                        'quantity' => $item->quantity,
                        'unit_price' => Money::format('0.00').__(' €'),
                        'amount' => Money::format('0.00').__(' €'),
                        'edition_number' => null,
                        'sku' => null,
                        'bundle_contents' => [],
                        'is_bundle_child' => true,
                    ];
                }

                $sets = max(0, (int) $item->quantity);
                $composition = [];
                $snapshot = is_array($item->orderItem?->bundle_snapshot) ? $item->orderItem->bundle_snapshot : [];

                foreach ($snapshot as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $perSet = max(0, (int) ($row['quantity'] ?? 0));
                    $childName = trim((string) ($row['name'] ?? ''));
                    $childSku = trim((string) ($row['sku'] ?? ''));

                    if ($perSet < 1 || $childName === '') {
                        continue;
                    }

                    $composition[] = [
                        'name' => $childName,
                        'quantity' => $perSet * $sets,
                        'sku' => $childSku !== '' ? $childSku : null,
                    ];
                }

                return [
                    'name' => $item->orderItem?->displayName() ?? $item->product?->translated('name') ?? __('Product'),
                    'quantity' => $item->quantity,
                    'unit_price' => Money::format((string) $item->unit_amount).__(' €'),
                    'amount' => Money::format(number_format((float) $item->unit_amount * $item->quantity, 2, '.', '')).__(' €'),
                    'edition_number' => $item->editionPiece?->edition_number,
                    'sku' => $item->orderItem?->displaySku(),
                    'bundle_contents' => $composition,
                    'is_bundle_child' => false,
                ];
            })
            ->values()
            ->all();
    }
}
