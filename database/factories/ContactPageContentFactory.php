<?php

namespace Database\Factories;

use App\Models\ContactPageContent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactPageContent>
 */
class ContactPageContentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => 'nl',
            'greeting_morning' => 'Goedemorgen uit Antwerpen',
            'greeting_afternoon' => 'Goedemiddag uit Antwerpen',
            'greeting_evening' => 'Goedenavond uit Antwerpen',
            'bubble_text' => fake()->sentence(),
            'direct_rows' => [
                ['label' => 'Algemeen', 'value' => 'hello@maisonanversa.com'],
            ],
        ];
    }
}
