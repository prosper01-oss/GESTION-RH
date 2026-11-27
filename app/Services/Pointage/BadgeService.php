<?php

namespace App\Services\Pointage;

use App\Enums\BadgeStatus;
use App\Enums\EmployeeStatus;
use App\Models\AuditLog;
use App\Models\Badge;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Cycle de vie des badges (annexe Sécurité, section 4.5) : émission, perte, désactivation.
 * Un agent n'a jamais plus d'un badge actif ; tous les badges émis restent en historique.
 */
class BadgeService
{
    /**
     * Émet un nouveau badge, avec un nouveau QR code ; le badge actif précédent est remplacé.
     */
    public function issue(Employee $employee, User $actor): Badge
    {
        if ($employee->status === EmployeeStatus::Inactif) {
            throw new ConflictHttpException("Impossible d'émettre un badge pour un agent inactif.");
        }

        return DB::transaction(function () use ($employee, $actor): Badge {
            $employee->badges()->active()->get()->each(
                fn (Badge $previous) => $this->close($previous, BadgeStatus::Remplace, 'Remplacé par un nouveau badge', $actor)
            );

            $badge = $employee->badges()->create([
                'token' => $this->uniqueToken(),
                'issued_on' => today(),
                'expires_on' => today()->addYears((int) config('omit.pointage.badge_validity_years')),
                'status' => BadgeStatus::Actif,
                'issued_by' => $actor->id,
            ]);

            AuditLog::record('badge.issued', $badge, newValues: [
                'employee_id' => $employee->id,
                'expires_on' => $badge->expires_on->toDateString(),
            ], actor: $actor);

            return $badge;
        });
    }

    /**
     * Badge perdu ou volé : désactivation immédiate et, si demandé, émission d'un nouveau badge.
     */
    public function declareLost(Badge $badge, string $reason, User $actor, bool $reissue = true): ?Badge
    {
        $this->ensureActive($badge);

        return DB::transaction(function () use ($badge, $reason, $actor, $reissue): ?Badge {
            $this->close($badge, BadgeStatus::Perdu, $reason, $actor);

            return $reissue ? $this->issue($badge->employee, $actor) : null;
        });
    }

    /**
     * Désactivation sans remplacement (départ de l'agent, badge retiré…).
     */
    public function deactivate(Badge $badge, string $reason, User $actor): Badge
    {
        $this->ensureActive($badge);

        return $this->close($badge, BadgeStatus::Desactive, $reason, $actor);
    }

    private function close(Badge $badge, BadgeStatus $status, string $reason, User $actor): Badge
    {
        $badge->update([
            'status' => $status,
            'deactivated_at' => now(),
            'deactivation_reason' => $reason,
            'deactivated_by' => $actor->id,
        ]);

        AuditLog::record('badge.'.$status->value, $badge, ['status' => BadgeStatus::Actif->value], ['status' => $status->value, 'reason' => $reason], $actor);

        return $badge;
    }

    private function ensureActive(Badge $badge): void
    {
        if ($badge->status !== BadgeStatus::Actif) {
            throw new ConflictHttpException("Ce badge n'est plus actif.");
        }
    }

    /**
     * Jeton aléatoire de 40 caractères : impossible à deviner, sans donnée personnelle.
     */
    private function uniqueToken(): string
    {
        do {
            $token = Str::random(40);
        } while (Badge::where('token', $token)->exists());

        return $token;
    }
}
