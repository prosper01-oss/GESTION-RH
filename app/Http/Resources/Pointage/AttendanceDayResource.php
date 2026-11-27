<?php

namespace App\Http\Resources\Pointage;

use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bilan journalier d'un agent, produit par App\Services\Pointage\AttendanceDayCalculator.
 *
 * @property array<string, mixed> $resource
 */
class AttendanceDayResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $day = $this->resource;

        return [
            'date' => $day['date'],
            'employee' => PointageEmployeeResource::make($day['employee']),
            'schedule' => $day['schedule'],
            'status' => $day['status']->value,
            'status_label' => $day['status']->label(),
            'is_working_day' => $day['is_working_day'],
            'justification' => $day['justification'],
            'first_entry' => $day['first_entry'],
            'last_exit' => $day['last_exit'],
            'late_minutes' => $day['late_minutes'],
            'early_departure_minutes' => $day['early_departure_minutes'],
            'overtime_minutes' => $day['overtime_minutes'],
            'overtime_status' => $day['overtime_status'],
            'worked_minutes' => $day['worked_minutes'],
            'expected_minutes' => $day['expected_minutes'],
            'incomplete' => $day['incomplete'],
            'in_progress' => $day['in_progress'],
            'missing_periods' => $day['missing_periods'],
            'attendances' => $day['attendances']->map(fn (Attendance $attendance): array => [
                'id' => $attendance->id,
                'time' => $attendance->recorded_at->format('H:i'),
                'recorded_at' => $attendance->recorded_at->format('Y-m-d\TH:i'),
                'type' => $attendance->type->value,
                'mode' => $attendance->mode->value,
                'reason' => $attendance->reason,
                'corrected' => $attendance->relationLoaded('corrections') && $attendance->corrections->isNotEmpty(),
            ])->values(),
        ];
    }
}
