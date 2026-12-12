<?php

namespace Database\Factories;

use App\Models\BagContent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BagContent>
 */
class BagContentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => 'nl',
            'title' => 'Jouw tas',
            'checkout_label' => 'Afrekenen',
        ];
    }
}
