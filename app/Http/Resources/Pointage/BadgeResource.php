<?php

namespace App\Http\Resources\Pointage;

use App\Models\Badge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Badge
 */
class BadgeResource extends JsonResource
{
    /**
     * Le jeton du QR code n'est jamais exposé : l'image du QR code est servie à part.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'issued_on' => $this->issued_on->toDateString(),
            'expires_on' => $this->expires_on->toDateString(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_expired' => $this->isExpired(),
            'expires_soon' => $this->expiresSoon(),
            'deactivated_at' => $this->deactivated_at?->toIso8601String(),
            'deactivation_reason' => $this->deactivation_reason,
            'issuer' => $this->whenLoaded('issuer', fn () => $this->issuer?->name),
            'deactivator' => $this->whenLoaded('deactivator', fn () => $this->deactivator?->name),
        ];
    }
}
