<?php

namespace Database\Factories;

use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ProductBundleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductBundleItem>
 */
class ProductBundleItemFactory extends Factory
{
    protected $model = ProductBundleItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bundle_product_id' => Product::factory()->state(['type' => ProductType::Bundle, 'stock_quantity' => null]),
            'child_product_id' => Product::factory(),
            'product_variant_id' => null,
            'quantity' => 1,
            'position' => 0,
        ];
    }
}
