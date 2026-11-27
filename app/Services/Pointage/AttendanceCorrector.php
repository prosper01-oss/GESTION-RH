<?php

namespace App\Services\Pointage;

use App\Enums\AttendanceMode;
use App\Enums\AttendanceType;
use App\Enums\CorrectionAction;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Corrections de pointage par l'Admin de sécurité (section 5.3) : chaque correction exige un motif
 * et conserve la valeur d'origine, l'auteur et la date. Un pointage n'est jamais supprimé.
 */
class AttendanceCorrector
{
    /**
     * Pointage oublié ajouté après coup.
     */
    public function add(Employee $employee, CarbonImmutable $recordedAt, AttendanceType $type, string $reason, User $author): Attendance
    {
        $this->ensureNotInFuture($recordedAt);

        return DB::transaction(function () use ($employee, $recordedAt, $type, $reason, $author): Attendance {
            $attendance = Attendance::create([
                'employee_id' => $employee->id,
                'work_date' => $recordedAt->toDateString(),
                'recorded_at' => $recordedAt,
                'type' => $type,
                'mode' => AttendanceMode::Manuel,
                'reason' => $reason,
                'recorded_by' => $author->id,
            ]);

            $this->trace($attendance, CorrectionAction::Ajout, null, $this->values($attendance), $reason, $author);

            return $attendance;
        });
    }

    /**
     * Heure ou sens d'un pointage corrigé.
     */
    public function modify(Attendance $attendance, CarbonImmutable $recordedAt, AttendanceType $type, string $reason, User $author): Attendance
    {
        $this->ensureNotCancelled($attendance);
        $this->ensureNotInFuture($recordedAt);

        $old = $this->values($attendance);
        if ($old['recorded_at'] === $recordedAt->format('Y-m-d H:i') && $old['type'] === $type->value) {
            throw ValidationException::withMessages(['recorded_at' => 'Aucune modification à enregistrer.']);
        }

        return DB::transaction(function () use ($attendance, $recordedAt, $type, $reason, $author, $old): Attendance {
            $attendance->update([
                'recorded_at' => $recordedAt,
                'work_date' => $recordedAt->toDateString(),
                'type' => $type,
            ]);

            $this->trace($attendance, CorrectionAction::Modification, $old, $this->values($attendance), $reason, $author);

            return $attendance;
        });
    }

    /**
     * Pointage erroné écarté des calculs, mais conservé.
     */
    public function cancel(Attendance $attendance, string $reason, User $author): Attendance
    {
        $this->ensureNotCancelled($attendance);

        return DB::transaction(function () use ($attendance, $reason, $author): Attendance {
            $old = $this->values($attendance);
            $attendance->update(['cancelled_at' => now()]);
            $this->trace($attendance, CorrectionAction::Annulation, $old, null, $reason, $author);

            return $attendance;
        });
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function trace(Attendance $attendance, CorrectionAction $action, ?array $old, ?array $new, string $reason, User $author): void
    {
        $attendance->corrections()->create([
            'action' => $action,
            'old_values' => $old,
            'new_values' => $new,
            'reason' => $reason,
            'corrected_by' => $author->id,
        ]);

        AuditLog::record('attendance.'.$action->value, $attendance, $old, ($new ?? []) + ['reason' => $reason], $author);
    }

    /**
     * @return array{recorded_at: string, type: string}
     */
    private function values(Attendance $attendance): array
    {
        return [
            'recorded_at' => $attendance->recorded_at->format('Y-m-d H:i'),
            'type' => $attendance->type->value,
        ];
    }

    private function ensureNotInFuture(CarbonImmutable $recordedAt): void
    {
        if ($recordedAt->isFuture()) {
            throw ValidationException::withMessages(['recorded_at' => "Un pointage ne peut pas être daté dans l'avenir."]);
        }
    }

    private function ensureNotCancelled(Attendance $attendance): void
    {
        if ($attendance->cancelled_at !== null) {
            throw new ConflictHttpException('Ce pointage a déjà été annulé.');
        }
    }
}
