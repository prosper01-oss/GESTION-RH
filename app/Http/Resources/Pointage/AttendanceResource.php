<?php

namespace App\Http\Resources\Pointage;

use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Attendance
 */
class AttendanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'work_date' => $this->work_date->toDateString(),
            'recorded_at' => $this->recorded_at->toIso8601String(),
            'time' => $this->recorded_at->format('H:i'),
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'mode' => $this->mode->value,
            'reason' => $this->reason,
            'employee' => $this->whenLoaded('employee', fn () => PointageEmployeeResource::make($this->employee)),
            'recorder' => $this->whenLoaded('recorder', fn () => $this->recorder?->name),
        ];
    }
}
