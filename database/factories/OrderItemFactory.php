<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An order creates its own first item; use this for further ones.
 *
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            'edition_piece_id' => null,
            'edition_number' => null,
            'quantity' => 1,
            'unit_amount' => '49.00',
            'released_quantity' => 0,
        ];
    }
}
