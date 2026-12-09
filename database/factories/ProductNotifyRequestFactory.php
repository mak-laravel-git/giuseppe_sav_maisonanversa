<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductNotifyRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductNotifyRequest>
 */
class ProductNotifyRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'user_id' => null,
            'email' => fake()->unique()->safeEmail(),
            'locale' => 'en',
            'consent_at' => now(),
            'consent_ip' => '127.0.0.1',
            'notified_at' => null,
        ];
    }

    public function notified(): static
    {
        return $this->state(['notified_at' => now()]);
    }
}
