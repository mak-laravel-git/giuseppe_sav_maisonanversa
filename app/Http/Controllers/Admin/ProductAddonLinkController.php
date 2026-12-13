<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateProductAddonLinksRequest;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Optional extras offered on a product page. Each link points at a Simple product.
 */
class ProductAddonLinkController extends Controller
{
    public function update(UpdateProductAddonLinksRequest $request, string $locale, Product $product): RedirectResponse
    {
        abort_if($product->isLimitedEdition(), 404);

        $rows = array_values($request->validated('addons'));

        DB::transaction(function () use ($product, $rows): void {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $keep = [];

            foreach ($rows as $position => $row) {
                $addonId = (int) $row['addon_product_id'];

                if ($addonId === (int) $locked->id) {
                    throw ValidationException::withMessages([
                        "addons.{$position}.addon_product_id" => __('A product cannot be an add-on of itself.'),
                    ]);
                }

                $addon = Product::query()->whereKey($addonId)->first();

                if ($addon === null || $addon->type !== ProductType::Simple) {
                    throw ValidationException::withMessages([
                        "addons.{$position}.addon_product_id" => __('Only simple stock products can be add-ons.'),
                    ]);
                }

                $link = $locked->addonLinks()->updateOrCreate(
                    ['addon_product_id' => $addon->id],
                    ['position' => $position],
                );

                $keep[] = $link->id;
            }

            $locked->addonLinks()->whereNotIn('id', $keep)->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Add-ons saved.')]);

        return back();
    }
}
