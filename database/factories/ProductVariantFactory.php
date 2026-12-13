<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'name' => fake()->unique()->word(),
            'stock_quantity' => 5,
            'amount' => null,
            'sku' => null,
            'position' => 0,
        ];
    }

    public function withOwnPrice(string $amount): static
    {
        return $this->state(['amount' => $amount]);
    }
}
