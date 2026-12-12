<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateProductBundleItemsRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Edition\EditionInventory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Children of a Set: which Simple products (and fixed options) one set takes.
 */
class ProductBundleItemController extends Controller
{
    public function update(UpdateProductBundleItemsRequest $request, string $locale, Product $product, EditionInventory $inventory): RedirectResponse
    {
        abort_unless($product->isBundle(), 404);

        $rows = array_values($request->validated('items'));

        DB::transaction(function () use ($product, $rows): void {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $keep = [];

            foreach ($rows as $position => $row) {
                $childId = (int) $row['child_product_id'];
                $variantId = filled($row['product_variant_id'] ?? null) ? (int) $row['product_variant_id'] : null;

                if ($childId === (int) $locked->id) {
                    throw ValidationException::withMessages([
                        "items.{$position}.child_product_id" => __('A set cannot contain itself.'),
                    ]);
                }

                $child = Product::query()->whereKey($childId)->first();

                if ($child === null || $child->type !== ProductType::Simple) {
                    throw ValidationException::withMessages([
                        "items.{$position}.child_product_id" => __('Only simple stock products can go in a set.'),
                    ]);
                }

                $variant = null;

                if ($variantId !== null) {
                    $variant = ProductVariant::query()
                        ->whereKey($variantId)
                        ->where('product_id', $child->id)
                        ->first();

                    if ($variant === null) {
                        throw ValidationException::withMessages([
                            "items.{$position}.product_variant_id" => __('This option does not belong to that product.'),
                        ]);
                    }
                } elseif ($child->hasVariants()) {
                    throw ValidationException::withMessages([
                        "items.{$position}.product_variant_id" => __('Choose a fixed option for this product.'),
                    ]);
                }

                $item = $locked->bundleItems()->updateOrCreate(
                    ['child_product_id' => $child->id],
                    [
                        'product_variant_id' => $variant?->id,
                        'quantity' => (int) $row['quantity'],
                        'position' => $position,
                    ],
                );

                $keep[] = $item->id;
            }

            $locked->bundleItems()->whereNotIn('id', $keep)->delete();
        });

        $inventory->bust($product);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Set contents saved.')]);

        return back();
    }
}
