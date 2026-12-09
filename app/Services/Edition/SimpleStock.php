<?php

namespace App\Services\Edition;

use App\Enums\ProductType;
use App\Exceptions\EditionSoldOutException;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class SimpleStock
{
    public function reserve(Product $product, int $quantity = 1): void
    {
        if ($product->type !== ProductType::Simple) {
            return;
        }

        DB::transaction(function () use ($product, $quantity): void {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->stock_quantity < $quantity) {
                throw new EditionSoldOutException;
            }

            $locked->decrement('stock_quantity', $quantity);
            app(EditionInventory::class)->bust($locked);
        });
    }

    public function release(Product $product, int $quantity = 1): void
    {
        if ($product->type !== ProductType::Simple) {
            return;
        }

        $product->increment('stock_quantity', $quantity);
        app(EditionInventory::class)->bust($product->fresh());
    }

    public function releaseOnRefund(Product $product): void
    {
        $this->release($product);
    }
}
