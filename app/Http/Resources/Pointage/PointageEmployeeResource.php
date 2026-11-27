<?php

namespace App\Http\Resources\Pointage;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Identité affichée au poste d'accueil : photo, nom, service (section 5.1), sans donnée personnelle superflue.
 *
 * @mixin Employee
 */
class PointageEmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'matricule' => $this->matricule,
            'nom' => $this->nom,
            'prenom' => $this->prenom,
            'position' => $this->position,
            'status' => $this->status->value,
            'has_photo' => $this->photo_path !== null,
            'department' => $this->whenLoaded('department', fn () => [
                'id' => $this->department->id,
                'name' => $this->department->name,
                'color' => $this->department->color,
            ]),
            'work_schedule_id' => $this->work_schedule_id,
            'work_schedule' => $this->whenLoaded('workSchedule', fn () => $this->workSchedule?->name),
            'active_badge' => $this->whenLoaded('activeBadge', fn () => $this->activeBadge ? BadgeResource::make($this->activeBadge) : null),
        ];
    }
}
