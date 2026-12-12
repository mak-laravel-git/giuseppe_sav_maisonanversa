<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductAddonLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductAddonLink>
 */
class ProductAddonLinkFactory extends Factory
{
    protected $model = ProductAddonLink::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'addon_product_id' => Product::factory(),
            'position' => 0,
        ];
    }
}
