<?php

namespace App\Services\Pointage;

use App\Enums\EmployeeStatus;
use App\Enums\OvertimeStatus;
use App\Enums\PermissionName;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OvertimeDecision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Validation des heures supplémentaires par la hiérarchie : le responsable du service de l'agent,
 * ou à défaut (service sans responsable ou responsable sans compte actif) le Médecin-Chef.
 * Même règle que les billets de sortie (R7).
 */
class OvertimeApprover
{
    public function __construct(private AttendanceDayCalculator $calculator) {}

    public function canDecide(User $user, Employee $employee): bool
    {
        if ($user->employee_id === $employee->id) {
            return false;
        }

        $employee->loadMissing('department.manager.user');
        $manager = $employee->department?->manager;
        $managerUser = $manager !== null && $manager->id !== $employee->id ? $manager->user : null;

        return $managerUser !== null && $managerUser->is_active
            ? $managerUser->is($user)
            : $user->hasPermission(PermissionName::DecideRequests);
    }

    /**
     * Journées avec heures supplémentaires que ce compte peut valider, sur la période.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function daysFor(User $user, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $employees = Employee::query()
            ->where('status', EmployeeStatus::Actif)
            ->with('department.manager.user')
            ->get()
            ->filter(fn (Employee $employee): bool => $this->canDecide($user, $employee))
            ->values();

        return $this->calculator->compute($employees, $from, $to)
            ->filter(fn (array $day): bool => $day['overtime_minutes'] > 0)
            ->values();
    }

    public function decide(User $user, Employee $employee, CarbonImmutable $date, OvertimeStatus $status, ?string $comment): OvertimeDecision
    {
        abort_unless($this->canDecide($user, $employee), 403, 'Vous ne validez pas les heures supplémentaires de cet agent.');

        $day = $this->calculator->compute(collect([$employee]), $date, $date)->first();
        if ($day['overtime_minutes'] === 0) {
            throw ValidationException::withMessages(['work_date' => "Aucune heure supplémentaire n'est constatée ce jour-là."]);
        }

        $decision = OvertimeDecision::where('employee_id', $employee->id)->whereDate('work_date', $date->toDateString())->first()
            ?? new OvertimeDecision(['employee_id' => $employee->id, 'work_date' => $date->toDateString()]);
        $decision->fill(['minutes' => $day['overtime_minutes'], 'status' => $status, 'comment' => $comment, 'decided_by' => $user->id])->save();

        AuditLog::record('overtime.'.$status->value, $decision, newValues: [
            'employee_id' => $employee->id,
            'work_date' => $date->toDateString(),
            'minutes' => $day['overtime_minutes'],
            'comment' => $comment,
        ], actor: $user);

        return $decision;
    }
}
