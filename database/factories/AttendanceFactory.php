<?php

namespace Database\Factories;

use App\Enums\AttendanceMode;
use App\Enums\AttendanceType;
use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'work_date' => today(),
            'recorded_at' => now(),
            'type' => AttendanceType::Entree,
            'mode' => AttendanceMode::Scan,
        ];
    }
}
