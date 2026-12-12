<?php

namespace App\Services\Edition;

use App\Enums\EditionPieceStatus;
use App\Enums\ProductType;
use App\Models\EditionPiece;
use App\Models\Product;
use App\Support\OpeningRegisterPresenter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class EditionInventory
{
    /**
     * @return array{
     *     total: int,
     *     archived: int,
     *     sellable: int,
     *     allocated: int,
     *     held: int,
     *     reserved: int,
     *     available: int,
     *     soldOut: bool,
     *     deliveryLabel: string|null,
     *     productName: string|null
     * }
     */
    public function snapshot(?Product $product = null): array
    {
        $product ??= Product::founding();

        if ($product === null) {
            return $this->emptySnapshot();
        }

        $snapshot = Cache::remember($this->cacheKey($product), now()->addMinutes(5), function () use ($product): array {
            if ($product->type === ProductType::Simple || $product->type === ProductType::Bundle) {
                $available = $product->stockOnHand();

                return [
                    'total' => $available,
                    'archived' => 0,
                    'sellable' => $available,
                    'allocated' => 0,
                    'held' => 0,
                    'reserved' => 0,
                    'available' => $available,
                    'soldOut' => $available === 0,
                    'deliveryLabel' => $product->expected_delivery_label,
                    'productName' => $product->name,
                ];
            }

            $total = (int) ($product->edition_total ?? 0);
            $pieces = EditionPiece::query()->where('product_id', $product->id);

            $archived = (clone $pieces)->where('status', EditionPieceStatus::Archive)->count();
            $allocated = (clone $pieces)->where('status', EditionPieceStatus::Allocated)->count();
            $returning = (clone $pieces)->where('status', EditionPieceStatus::Returning)->count();
            $held = (clone $pieces)->where('status', EditionPieceStatus::Reserved)->count();
            $available = (clone $pieces)->where('status', EditionPieceStatus::Available)->count();
            $sellable = max(0, $total - $archived);
            $owned = $allocated + $returning;

            return [
                'total' => $total,
                'archived' => $archived,
                'sellable' => $sellable,
                'allocated' => $owned,
                'held' => $held,
                'reserved' => $owned,
                'available' => $available,
                'soldOut' => $sellable === 0 || $owned >= $sellable,
                'deliveryLabel' => $product->expected_delivery_label,
                'productName' => $product->name,
            ];
        });

        $snapshot['productName'] = $product->translated('name');
        $deliveryLabel = $product->translated('expected_delivery_label')
            ?: $snapshot['deliveryLabel'];
        $snapshot['deliveryLabel'] = is_string($deliveryLabel) && $deliveryLabel !== ''
            ? __($deliveryLabel)
            : $deliveryLabel;

        return $snapshot;
    }

    /**
     * Clears now, and again once any open transaction commits, so a request that
     * reads in between cannot leave the old state cached.
     */
    public function bust(?Product $product = null): void
    {
        $product ??= Product::founding();

        if ($product === null) {
            return;
        }

        $this->forget($product);

        DB::afterCommit(fn () => $this->forget($product));
    }

    public function cacheKey(Product $product): string
    {
        return 'maison.edition.snapshot.'.$product->id;
    }

    private function forget(Product $product): void
    {
        Cache::forget($this->cacheKey($product));
        // The opening's number tiles show the same state, so they refresh with it.
        Cache::forget(OpeningRegisterPresenter::cacheKey($product));
    }

    /**
     * @return array{
     *     total: int,
     *     archived: int,
     *     sellable: int,
     *     allocated: int,
     *     held: int,
     *     reserved: int,
     *     available: int,
     *     soldOut: bool,
     *     deliveryLabel: string|null,
     *     productName: string|null
     * }
     */
    private function emptySnapshot(): array
    {
        return [
            'total' => 0,
            'archived' => 0,
            'sellable' => 0,
            'allocated' => 0,
            'held' => 0,
            'reserved' => 0,
            'available' => 0,
            'soldOut' => true,
            'deliveryLabel' => null,
            'productName' => null,
        ];
    }
}
