<?php

namespace App\Services\Pointage;

use App\Enums\AttendanceType;
use App\Enums\DayStatus;
use App\Enums\EmployeeStatus;
use App\Enums\ScanOutcome;
use App\Models\Attendance;
use App\Models\Badge;
use App\Models\BadgeScan;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Tableau de bord de l'Admin de sécurité (section 6.1) : présence en temps réel et alertes.
 */
class SecurityDashboard
{
    /**
     * Journées passées examinées pour signaler les pointages incomplets.
     */
    private const INCOMPLETE_LOOKBACK_DAYS = 7;

    public function __construct(private AttendanceDayCalculator $calculator) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $employees = Employee::query()->where('status', EmployeeStatus::Actif)->with(['department', 'workSchedule'])->orderBy('nom')->get();
        $today = today()->toImmutable();
        $counts = $this->calculator->compute($employees, $today, $today)->countBy(fn (array $day): string => $day['status']->value);

        return [
            'counts' => [
                'total' => $employees->count(),
                'present' => ($counts[DayStatus::Present->value] ?? 0) + ($counts[DayStatus::Retard->value] ?? 0) + ($counts[DayStatus::Incomplet->value] ?? 0),
                'retard' => $counts[DayStatus::Retard->value] ?? 0,
                'absent' => $counts[DayStatus::Absent->value] ?? 0,
                'justifie' => ($counts[DayStatus::Conge->value] ?? 0) + ($counts[DayStatus::Permission->value] ?? 0),
                'a_venir' => $counts[DayStatus::AVenir->value] ?? 0,
            ],
            'on_site' => $this->onSite(),
            'alerts' => [
                'expired_badges' => $this->expiredBadges(),
                'expiring_badges' => Badge::active()
                    ->whereBetween('expires_on', [today(), today()->addDays((int) config('omit.pointage.badge_renewal_alert_days'))])
                    ->count(),
                'without_badge' => Employee::query()
                    ->where('status', EmployeeStatus::Actif)
                    ->whereDoesntHave('badges', fn (Builder $badges) => $badges->active())
                    ->count(),
                'incomplete' => $this->incompleteDays($employees),
                'refused' => $this->refusedToday(),
            ],
        ];
    }

    /**
     * Agents actuellement dans l'établissement : dernier pointage valide du jour = entrée.
     *
     * @return list<array<string, mixed>>
     */
    private function onSite(): array
    {
        return Attendance::valid()
            ->with('employee.department')
            ->whereDate('work_date', today())
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get()
            ->groupBy('employee_id')
            ->map(fn ($attendances) => $attendances->last())
            ->filter(fn (Attendance $last): bool => $last->type === AttendanceType::Entree)
            ->sortBy(fn (Attendance $last): string => $last->employee->nom)
            ->map(fn (Attendance $last): array => [
                'employee_id' => $last->employee_id,
                'name' => mb_strtoupper($last->employee->nom).' '.$last->employee->prenom,
                'matricule' => $last->employee->matricule,
                'department' => $last->employee->department?->name,
                'color' => $last->employee->department?->color,
                'since' => $last->recorded_at->format('H:i'),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function expiredBadges(): array
    {
        return Badge::active()
            ->with('employee')
            ->where('expires_on', '<', today())
            ->orderBy('expires_on')
            ->limit(50)
            ->get()
            ->map(fn (Badge $badge): array => [
                'employee_id' => $badge->employee_id,
                'name' => mb_strtoupper($badge->employee->nom).' '.$badge->employee->prenom,
                'expires_on' => $badge->expires_on->toDateString(),
            ])
            ->all();
    }

    /**
     * Pointages incomplets des derniers jours, à régulariser par une correction.
     *
     * @param  Collection<int, Employee>  $employees
     * @return list<array<string, mixed>>
     */
    private function incompleteDays($employees): array
    {
        return $this->calculator->compute($employees, today()->toImmutable()->subDays(self::INCOMPLETE_LOOKBACK_DAYS), today()->toImmutable()->subDay())
            ->where('incomplete', true)
            ->sortByDesc('date')
            ->map(fn (array $day): array => [
                'employee_id' => $day['employee']->id,
                'name' => mb_strtoupper($day['employee']->nom).' '.$day['employee']->prenom,
                'date' => $day['date'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function refusedToday(): array
    {
        return BadgeScan::query()
            ->with('employee')
            ->whereNotIn('outcome', [ScanOutcome::Accepte, ScanOutcome::DejaPointe])
            ->where('created_at', '>=', today())
            ->latest('created_at')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (BadgeScan $scan): array => [
                'time' => $scan->created_at->format('H:i'),
                'name' => $scan->employee ? mb_strtoupper($scan->employee->nom).' '.$scan->employee->prenom : 'Badge non reconnu',
                'outcome' => $scan->outcome->label(),
            ])
            ->all();
    }
}
