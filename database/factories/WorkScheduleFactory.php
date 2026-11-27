<?php

namespace Database\Factories;

use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkSchedule>
 */
class WorkScheduleFactory extends Factory
{
    /**
     * Profil « Standard » : 08h00 – 12h00 et 15h00 – 17h30.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Horaire '.fake()->unique()->word(),
            'morning_start' => '08:00',
            'morning_end' => '12:00',
            'afternoon_start' => '15:00',
            'afternoon_end' => '17:30',
            'late_tolerance_minutes' => 10,
            'is_default' => false,
        ];
    }

    /**
     * Journée continue du laboratoire : 07h00 – 15h00.
     */
    public function continuous(): static
    {
        return $this->state(fn (): array => [
            'morning_start' => '07:00',
            'morning_end' => '15:00',
            'afternoon_start' => null,
            'afternoon_end' => null,
        ]);
    }
}
