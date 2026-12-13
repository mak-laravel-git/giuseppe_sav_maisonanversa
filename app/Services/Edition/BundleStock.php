<?php

namespace App\Services\Edition;

use App\Enums\ProductType;
use App\Exceptions\EditionSoldOutException;
use App\Models\Product;
use App\Models\ProductBundleItem;
use App\Support\CatalogSku;
use Illuminate\Support\Facades\DB;

/**
 * Takes and returns the child stock of a Set. The set itself has no stock row;
 * buying one set takes each child's fixed quantity (and fixed option when set).
 */
class BundleStock
{
    public function __construct(private SimpleStock $simpleStock) {}

    /**
     * How many complete sets can be sold from the children's stock right now.
     */
    public function availableSets(Product $bundle): int
    {
        if ($bundle->type !== ProductType::Bundle) {
            return 0;
        }

        $bundle->loadMissing(['bundleItems.child', 'bundleItems.variant']);

        if ($bundle->bundleItems->isEmpty()) {
            return 0;
        }

        $sets = PHP_INT_MAX;

        foreach ($bundle->bundleItems as $item) {
            if (! $this->itemIsSellable($item)) {
                return 0;
            }

            $childStock = $this->childUnitsOnHand($item);

            if ($item->quantity < 1) {
                return 0;
            }

            $sets = min($sets, intdiv($childStock, $item->quantity));
        }

        return max(0, $sets === PHP_INT_MAX ? 0 : $sets);
    }

    /**
     * @throws EditionSoldOutException
     */
    public function reserve(Product $bundle, int $quantity = 1): void
    {
        if ($bundle->type !== ProductType::Bundle) {
            return;
        }

        DB::transaction(function () use ($bundle, $quantity): void {
            $locked = Product::query()->whereKey($bundle->id)->lockForUpdate()->firstOrFail();
            $locked->load(['bundleItems.child', 'bundleItems.variant']);

            if ($this->availableSets($locked) < $quantity) {
                throw new EditionSoldOutException;
            }

            foreach ($locked->bundleItems as $item) {
                if (! $this->itemIsSellable($item)) {
                    throw new EditionSoldOutException;
                }

                $units = $item->unitsFor($quantity);
                $child = $item->child;

                if ($child === null || $units < 1) {
                    throw new EditionSoldOutException;
                }

                // Child must stay Simple: SimpleStock no-ops for other types.
                $this->simpleStock->reserve($child, $units, $item->variant);
            }

            app(EditionInventory::class)->bust($locked);
        });
    }

    /**
     * Puts child stock back from a saved purchase snapshot (not the live composition).
     *
     * @param  list<array{product_id: int, product_variant_id: int|null, quantity: int}>  $snapshot
     */
    public function releaseFromSnapshot(Product $bundle, array $snapshot, int $bundleQuantity = 1): void
    {
        if ($bundleQuantity < 1 || $snapshot === []) {
            return;
        }

        foreach ($snapshot as $row) {
            $childId = (int) ($row['product_id'] ?? 0);
            $perSet = max(0, (int) ($row['quantity'] ?? 0));
            $units = $perSet * $bundleQuantity;

            if ($childId < 1 || $units < 1) {
                continue;
            }

            $child = Product::query()->find($childId);

            if ($child === null) {
                continue;
            }

            $variantId = isset($row['product_variant_id']) ? (int) $row['product_variant_id'] : null;
            $this->simpleStock->release($child, $units, $variantId > 0 ? $variantId : null);
        }

        app(EditionInventory::class)->bust($bundle);
    }

    /**
     * Composition frozen on the order line so a later admin edit cannot change a refund.
     *
     * @return list<array{product_id: int, product_variant_id: int|null, quantity: int, name: string, sku: string|null}>
     */
    public function snapshot(Product $bundle): array
    {
        $bundle->loadMissing(['bundleItems.child', 'bundleItems.variant']);

        return $bundle->bundleItems
            ->map(function (ProductBundleItem $item): array {
                $child = $item->child;
                $name = $child?->translated('name') ?? __('Product');

                if ($item->variant !== null) {
                    $name .= ' · '.$item->variant->label();
                }

                return [
                    'product_id' => (int) $item->child_product_id,
                    'product_variant_id' => $item->product_variant_id !== null ? (int) $item->product_variant_id : null,
                    'quantity' => (int) $item->quantity,
                    'name' => $name,
                    'sku' => CatalogSku::forBundleChild($child, $item->variant),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * A row is sellable only while the child is still a Simple product and, when
     * that child has options, a fixed option is still attached.
     */
    private function itemIsSellable(ProductBundleItem $item): bool
    {
        $child = $item->child;

        if ($child === null || $child->type !== ProductType::Simple) {
            return false;
        }

        if ($item->variant !== null) {
            return (int) $item->variant->product_id === (int) $child->id;
        }

        return ! $child->hasVariants();
    }

    private function childUnitsOnHand(ProductBundleItem $item): int
    {
        if ($item->variant !== null) {
            return max(0, (int) $item->variant->stock_quantity);
        }

        $child = $item->child;

        if ($child === null) {
            return 0;
        }

        return max(0, (int) $child->stock_quantity);
    }
}
