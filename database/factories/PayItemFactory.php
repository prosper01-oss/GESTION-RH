<?php

namespace Database\Factories;

use App\Enums\PayItemType;
use App\Models\PayItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayItem>
 */
class PayItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->regexify('[A-Z_]{6,12}'),
            'name' => fake()->words(2, true),
            'type' => fake()->randomElement(PayItemType::cases())->value,
            'is_cnaps_base' => false,
            'is_irsa_base' => false,
            'is_capped' => false,
            'is_system' => false,
            'is_active' => true,
            'display_order' => fake()->numberBetween(1, 99),
        ];
    }

    public function gain(): static
    {
        return $this->state(fn (array $attributes): array => ['type' => PayItemType::Gain->value]);
    }

    public function retenue(): static
    {
        return $this->state(fn (array $attributes): array => ['type' => PayItemType::Retenue->value]);
    }
}
