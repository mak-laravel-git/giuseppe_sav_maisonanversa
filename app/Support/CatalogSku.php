<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * Optional stock-keeping codes for Simple/Set products and their options.
 * Empty is allowed; when set, the value must be unique across the whole catalog
 * (products and variants), compared without regard to letter case.
 */
class CatalogSku
{
    public static function normalize(mixed $value): ?string
    {
        $sku = trim((string) $value);

        return $sku === '' ? null : $sku;
    }

    /**
     * Whether another product or option already uses this code.
     */
    public static function isTaken(
        string $sku,
        ?int $ignoreProductId = null,
        ?int $ignoreVariantId = null,
    ): bool {
        $needle = mb_strtolower($sku);

        $productTaken = Product::query()
            ->when($ignoreProductId !== null, fn ($query) => $query->whereKeyNot($ignoreProductId))
            ->whereNotNull('sku')
            ->whereRaw('LOWER(sku) = ?', [$needle])
            ->exists();

        if ($productTaken) {
            return true;
        }

        return ProductVariant::query()
            ->when($ignoreVariantId !== null, fn ($query) => $query->whereKeyNot($ignoreVariantId))
            ->whereNotNull('sku')
            ->whereRaw('LOWER(sku) = ?', [$needle])
            ->exists();
    }

    /**
     * The code frozen on an order line: the option's code, else the product's,
     * else a limited-edition computed code when a number was bought.
     */
    public static function forLine(
        Product $product,
        ?ProductVariant $variant = null,
        ?int $editionNumber = null,
    ): ?string {
        if ($variant !== null) {
            $fromVariant = self::normalize($variant->sku);

            if ($fromVariant !== null) {
                return $fromVariant;
            }
        }

        $fromProduct = self::normalize($product->sku);

        if ($fromProduct !== null) {
            return $fromProduct;
        }

        if ($product->isLimitedEdition() && $editionNumber !== null && $editionNumber > 0) {
            return $product->formatEditionSku($editionNumber);
        }

        return null;
    }

    /**
     * SKU of a set child as stored in the bundle snapshot.
     */
    public static function forBundleChild(?Product $child, ?ProductVariant $variant = null): ?string
    {
        if ($child === null) {
            return null;
        }

        return self::forLine($child, $variant);
    }

    /**
     * True when the same code appears more than once in a list (ignoring empties).
     *
     * @param  list<?string>  $skus
     */
    public static function hasDuplicates(array $skus): bool
    {
        $normalized = collect($skus)
            ->map(fn (mixed $sku): ?string => self::normalize($sku))
            ->filter()
            ->map(fn (string $sku): string => mb_strtolower($sku));

        return $normalized->count() !== $normalized->unique()->count();
    }

    /**
     * Driver-safe unique indexes already exist; this is only for app-level checks
     * that span both tables. Kept as a query helper for tests.
     */
    public static function occupiedLowerValues(): array
    {
        $products = DB::table('products')->whereNotNull('sku')->pluck('sku');
        $variants = DB::table('product_variants')->whereNotNull('sku')->pluck('sku');

        return $products
            ->merge($variants)
            ->map(fn (mixed $sku): string => mb_strtolower((string) $sku))
            ->unique()
            ->values()
            ->all();
    }
}
