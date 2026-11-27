<?php

namespace App\Services\Pointage;

use App\Enums\AttendanceMode;
use App\Enums\AttendanceType;
use App\Enums\BadgeStatus;
use App\Enums\EmployeeStatus;
use App\Enums\PermissionName;
use App\Enums\ScanOutcome;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Badge;
use App\Models\BadgeScan;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Notifications\RefusedBadgeAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Enregistrement des pointages au poste d'accueil (annexe Sécurité, section 5).
 */
class AttendanceRecorder
{
    /**
     * Traite la lecture d'un QR code : chaque tentative est inscrite au journal des accès.
     *
     * @return array{outcome: ScanOutcome, employee: ?Employee, attendance: ?Attendance}
     */
    public function scan(string $payload, User $operator): array
    {
        $token = Badge::tokenFromPayload($payload);
        $badge = $token === null ? null : Badge::with('employee.department')->where('token', $token)->first();
        $employee = $badge?->employee;
        $attendance = null;

        $outcome = match (true) {
            $badge === null => ScanOutcome::Inconnu,
            $badge->status !== BadgeStatus::Actif => ScanOutcome::BadgeInactif,
            $badge->isExpired() => ScanOutcome::BadgeExpire,
            $employee->status === EmployeeStatus::Inactif => ScanOutcome::AgentInactif,
            default => null,
        };

        if ($outcome === null) {
            $recent = $this->recentAttendance($employee, now()->toImmutable());
            if ($recent !== null) {
                $outcome = ScanOutcome::DejaPointe;
                $attendance = $recent;
            } else {
                $outcome = ScanOutcome::Accepte;
                $attendance = $this->store($employee, now()->toImmutable(), AttendanceMode::Scan, $operator, badge: $badge);
            }
        }

        if ($outcome === ScanOutcome::BadgeInactif) {
            $this->alertSecurityAdmins($badge);
        }

        BadgeScan::create([
            'badge_id' => $badge?->id,
            'employee_id' => $employee?->id,
            'attendance_id' => $attendance?->id,
            'outcome' => $outcome,
            'scanned_by' => $operator->id,
        ]);

        return ['outcome' => $outcome, 'employee' => $employee, 'attendance' => $attendance];
    }

    /**
     * Pointage de l'agent connecté, après le scan du QR mural avec son téléphone.
     * Le ticket du QR est vérifié par l'appelant ; chaque tentative est inscrite au journal des accès.
     *
     * @return array{outcome: ScanOutcome, employee: ?Employee, attendance: ?Attendance}
     */
    public function recordFromKiosk(User $user, bool $claimIsValid): array
    {
        $employee = $user->employee()->with('department')->first();
        $attendance = null;

        $outcome = match (true) {
            $employee === null => ScanOutcome::SansFiche,
            ! $claimIsValid => ScanOutcome::QrPerime,
            $employee->status === EmployeeStatus::Inactif => ScanOutcome::AgentInactif,
            default => null,
        };

        if ($outcome === null) {
            $moment = now()->toImmutable();
            $attendance = $this->recentAttendance($employee, $moment);
            if ($attendance !== null) {
                $outcome = ScanOutcome::DejaPointe;
            } else {
                $outcome = ScanOutcome::Accepte;
                $attendance = $this->store($employee, $moment, AttendanceMode::Borne, $user);
            }
        }

        BadgeScan::create([
            'employee_id' => $employee?->id,
            'attendance_id' => $attendance?->id,
            'outcome' => $outcome,
            'scanned_by' => $user->id,
        ]);

        return ['outcome' => $outcome, 'employee' => $employee, 'attendance' => $attendance];
    }

    /**
     * Badge oublié : saisie par l'agent de sécurité après vérification d'identité, motif obligatoire.
     */
    public function recordManually(Employee $employee, string $reason, User $operator, ?AttendanceType $type = null): Attendance
    {
        if ($employee->status === EmployeeStatus::Inactif) {
            throw ValidationException::withMessages(['employee_id' => 'Cet agent est inactif.']);
        }

        $moment = now()->toImmutable();
        if ($this->recentAttendance($employee, $moment) !== null) {
            throw ValidationException::withMessages(['employee_id' => 'Déjà pointé il y a moins de '.config('omit.pointage.duplicate_window_minutes').' minutes.']);
        }

        $attendance = $this->store($employee, $moment, AttendanceMode::Manuel, $operator, $type, reason: $reason);

        AuditLog::record('attendance.manual', $attendance, newValues: [
            'employee_id' => $employee->id,
            'type' => $attendance->type->value,
            'reason' => $reason,
        ], actor: $operator);

        return $attendance;
    }

    /**
     * Entrée ou sortie, d'après les pointages du jour et le créneau le plus proche du profil d'horaire.
     *
     * Sans entrée en cours, c'est une entrée. Avec une entrée en cours, c'est une sortie,
     * sauf si l'heure est plus proche de l'entrée d'une période suivante (sortie de midi oubliée) :
     * l'entrée précédente reste alors incomplète.
     */
    public function determineType(Employee $employee, CarbonImmutable $moment): AttendanceType
    {
        $lastToday = Attendance::valid()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $moment->toDateString())
            ->where('recorded_at', '<=', $moment)
            ->latest('recorded_at')
            ->latest('id')
            ->first();

        if ($lastToday === null || $lastToday->type === AttendanceType::Sortie) {
            return AttendanceType::Entree;
        }

        $schedule = $this->scheduleFor($employee);
        if ($schedule === null || $schedule->isContinuous()) {
            return AttendanceType::Sortie;
        }

        $nearest = $schedule->nearestSlot($moment);
        $isLaterPeriodEntry = $nearest['type'] === AttendanceType::Entree
            && $this->period($nearest['key']) > $this->period($schedule->nearestSlot($lastToday->recorded_at)['key']);

        return $isLaterPeriodEntry ? AttendanceType::Entree : AttendanceType::Sortie;
    }

    public function scheduleFor(Employee $employee): ?WorkSchedule
    {
        return $employee->workSchedule ?? WorkSchedule::fallback();
    }

    private function store(Employee $employee, CarbonImmutable $moment, AttendanceMode $mode, User $operator, ?AttendanceType $type = null, ?Badge $badge = null, ?string $reason = null): Attendance
    {
        return Attendance::create([
            'employee_id' => $employee->id,
            'badge_id' => $badge?->id,
            'work_date' => $moment->toDateString(),
            'recorded_at' => $moment,
            'type' => $type ?? $this->determineType($employee, $moment),
            'mode' => $mode,
            'reason' => $reason,
            'recorded_by' => $operator->id,
        ]);
    }

    /**
     * Pointage enregistré dans le délai anti-doublon (2 minutes par défaut).
     */
    private function recentAttendance(Employee $employee, CarbonImmutable $moment): ?Attendance
    {
        return Attendance::valid()
            ->where('employee_id', $employee->id)
            ->where('recorded_at', '>', $moment->subMinutes((int) config('omit.pointage.duplicate_window_minutes')))
            ->latest('recorded_at')
            ->first();
    }

    /**
     * Une alerte par badge et par quart d'heure : des présentations répétées ne multiplient pas les notifications.
     */
    private function alertSecurityAdmins(Badge $badge): void
    {
        $alreadyAlerted = BadgeScan::where('badge_id', $badge->id)
            ->where('outcome', ScanOutcome::BadgeInactif)
            ->where('created_at', '>=', now()->subMinutes(15))
            ->exists();

        if ($alreadyAlerted) {
            return;
        }

        $admins = User::query()
            ->where('is_active', true)
            ->whereHas('roles.permissions', fn ($query) => $query->where('name', PermissionName::ManageBadges->value))
            ->get();

        Notification::send($admins, new RefusedBadgeAlert($badge, now()->format('d/m/Y à H:i')));
    }

    private function period(string $slotKey): int
    {
        return str_starts_with($slotKey, 'afternoon') ? 1 : 0;
    }
}
