<?php

namespace Database\Factories;

use App\Enums\BadgeStatus;
use App\Models\Badge;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Badge>
 */
class BadgeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'token' => Str::random(40),
            'issued_on' => today(),
            'expires_on' => today()->addYears(2),
            'status' => BadgeStatus::Actif,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'issued_on' => today()->subYears(2)->subDay(),
            'expires_on' => today()->subDay(),
        ]);
    }

    public function lost(): static
    {
        return $this->state(fn (): array => [
            'status' => BadgeStatus::Perdu,
            'deactivated_at' => now(),
            'deactivation_reason' => 'Perdu',
        ]);
    }
}
