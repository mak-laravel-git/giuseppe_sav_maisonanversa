<?php

namespace App\Services\Edition;

use App\Enums\ProductType;
use App\Exceptions\EditionSoldOutException;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class SimpleStock
{
    /**
     * Takes units of the product, or of the chosen option when the product has
     * options (the option's own stock is then the one that counts).
     *
     * @throws EditionSoldOutException
     */
    public function reserve(Product $product, int $quantity = 1, ?ProductVariant $variant = null): void
    {
        if ($product->type !== ProductType::Simple) {
            return;
        }

        DB::transaction(function () use ($product, $quantity, $variant): void {
            if ($variant !== null) {
                $locked = ProductVariant::query()
                    ->whereKey($variant->id)
                    ->where('product_id', $product->id)
                    ->lockForUpdate()
                    ->first();
            } else {
                $locked = Product::query()->whereKey($product->id)->lockForUpdate()->first();
            }

            if ($locked === null || (int) $locked->stock_quantity < $quantity) {
                throw new EditionSoldOutException;
            }

            $locked->decrement('stock_quantity', $quantity);
            app(EditionInventory::class)->bust($product);
        });
    }

    public function release(Product $product, int $quantity = 1, ?int $variantId = null): void
    {
        if ($product->type !== ProductType::Simple) {
            return;
        }

        if ($variantId !== null) {
            $variant = ProductVariant::query()->whereKey($variantId)->where('product_id', $product->id)->first();

            // An option the admin has since removed has no stock left to give back to.
            $variant?->increment('stock_quantity', $quantity);
        } else {
            $product->increment('stock_quantity', $quantity);
        }

        app(EditionInventory::class)->bust($product->fresh());
    }

    public function releaseOnRefund(Product $product): void
    {
        $this->release($product);
    }
}
