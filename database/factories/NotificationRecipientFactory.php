<?php

namespace Database\Factories;

use App\Enums\NotificationEmailType;
use App\Models\NotificationRecipient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationRecipient>
 */
class NotificationRecipientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'types' => [NotificationEmailType::Contact->value],
            'is_active' => true,
        ];
    }

    public function receiving(NotificationEmailType ...$types): static
    {
        return $this->state(fn (): array => [
            'types' => array_map(fn (NotificationEmailType $type): string => $type->value, $types),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
