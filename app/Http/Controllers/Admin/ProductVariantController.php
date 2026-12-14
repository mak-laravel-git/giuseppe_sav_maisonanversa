<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateProductVariantsRequest;
use App\Models\Product;
use App\Services\Edition\EditionInventory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The free options (size, colour, ...) of a stock product: each with its own
 * stock and, when it should cost something else, its own price and photo. The
 * list is saved as a whole, in the order shown.
 */
class ProductVariantController extends Controller
{
    public function update(UpdateProductVariantsRequest $request, string $locale, Product $product, EditionInventory $inventory): RedirectResponse
    {
        abort_unless($product->isSimple(), 404);

        $rows = array_values($request->validated('variants'));

        DB::transaction(function () use ($product, $rows): void {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $existing = $locked->variants()->get()->keyBy('id');
            $keep = [];

            foreach ($rows as $position => $row) {
                $id = isset($row['id']) ? (int) $row['id'] : null;

                if ($id !== null && ! $existing->has($id)) {
                    throw ValidationException::withMessages(["variants.{$position}.id" => __('This option no longer exists.')]);
                }

                $values = [
                    'name' => trim((string) $row['name']),
                    'name_en' => $this->nullable($row['name_en'] ?? null),
                    'name_fr' => $this->nullable($row['name_fr'] ?? null),
                    'stock_quantity' => (int) $row['stock_quantity'],
                    'amount' => filled($row['amount'] ?? null) ? number_format((float) $row['amount'], 2, '.', '') : null,
                    'sku' => $this->nullable($row['sku'] ?? null),
                    'position' => $position,
                ];

                if (isset($row['image'])) {
                    $values['image_path'] = $row['image']->store('products/variants', 'public');
                } elseif ($row['remove_image'] ?? false) {
                    $values['image_path'] = null;
                }

                $variant = $id !== null
                    ? tap($existing->get($id))->update($values)
                    : $locked->variants()->create($values);

                $keep[] = $variant->id;
            }

            $locked->variants()->whereNotIn('id', $keep)->get()->each->delete();
        });

        $inventory->bust($product);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Options saved.')]);

        return back();
    }

    private function nullable(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
