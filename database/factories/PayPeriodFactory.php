<?php

namespace Database\Factories;

use App\Enums\PayPeriodStatus;
use App\Models\PayPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayPeriod>
 */
class PayPeriodFactory extends Factory
{
    public function definition(): array
    {
        return [
            'year' => 2026,
            'month' => fake()->numberBetween(1, 12),
            'status' => PayPeriodStatus::Ouverte,
            'opened_by' => User::factory(),
            'notes' => null,
        ];
    }

    public function forMonth(int $year, int $month): static
    {
        return $this->state(fn (array $attributes): array => [
            'year' => $year,
            'month' => $month,
        ]);
    }

    public function calculee(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PayPeriodStatus::Calculee,
            'calculated_at' => now(),
        ]);
    }

    public function validee(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PayPeriodStatus::Validee,
            'calculated_at' => now(),
            'validated_at' => now(),
        ]);
    }
}
