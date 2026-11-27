<?php

namespace App\Services\Pointage;

use App\Enums\AttendanceType;
use App\Enums\DayStatus;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequestDetail;
use App\Models\OvertimeDecision;
use App\Models\PermissionRequestDetail;
use App\Models\PublicHoliday;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Bilan journalier de présence (annexe Sécurité, section 5.2) : retards, départs anticipés,
 * heures supplémentaires, pointages incomplets et absences, à partir des pointages valides,
 * du profil d'horaire, des jours fériés et des congés et permissions accordés.
 *
 * @phpstan-type Period array{key: string, label: string, start: CarbonImmutable, end: CarbonImmutable}
 * @phpstan-type DaySummary array{
 *     employee: Employee, date: string, schedule: ?string, status: DayStatus, is_working_day: bool,
 *     justification: ?string, attendances: Collection<int, Attendance>, first_entry: ?string, last_exit: ?string,
 *     late_minutes: int, early_departure_minutes: int, overtime_minutes: int, overtime_status: ?string,
 *     worked_minutes: int, expected_minutes: int, incomplete: bool, in_progress: bool, missing_periods: list<string>
 * }
 */
class AttendanceDayCalculator
{
    /**
     * Statuts d'une demande accordée : l'agent n'est pas déclaré absent.
     */
    private const GRANTED = [RequestStatus::Approuvee, RequestStatus::Finalisee, RequestStatus::Terminee];

    /**
     * Bilans de chaque agent pour chaque jour de la période.
     *
     * @param  Collection<int, Employee>  $employees
     * @return Collection<int, DaySummary>
     */
    public function compute(Collection $employees, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $from = $from->startOfDay();
        $to = $to->startOfDay();
        $employees = (new EloquentCollection($employees->all()))->loadMissing(['department', 'workSchedule']);
        $ids = $employees->pluck('id');

        $attendances = Attendance::valid()
            ->whereIn('employee_id', $ids)
            ->whereDate('work_date', '>=', $from->toDateString())
            ->whereDate('work_date', '<=', $to->toDateString())
            ->with('corrections')
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Attendance $attendance): string => $attendance->employee_id.'|'.$attendance->work_date->toDateString());

        $leaves = $this->grantedLeaves($ids, $from, $to)->groupBy(fn (LeaveRequestDetail $leave): int => $leave->request->employee_id);
        $permissions = $this->grantedPermissions($ids, $from, $to)->groupBy(fn (PermissionRequestDetail $permission): int => $permission->request->employee_id);
        $decisions = OvertimeDecision::whereIn('employee_id', $ids)
            ->whereDate('work_date', '>=', $from->toDateString())
            ->whereDate('work_date', '<=', $to->toDateString())
            ->get()
            ->keyBy(fn (OvertimeDecision $decision): string => $decision->employee_id.'|'.$decision->work_date->toDateString());
        $holidays = PublicHoliday::datesBetween($from, $to)->flip();
        $fallback = WorkSchedule::fallback();

        $days = collect();
        foreach ($employees as $employee) {
            $schedule = $employee->workSchedule ?? $fallback;
            for ($date = $from; $date->lte($to); $date = $date->addDay()) {
                $key = $employee->id.'|'.$date->toDateString();
                $days->push($this->day(
                    $employee,
                    $date,
                    $schedule,
                    $attendances->get($key, collect()),
                    $leaves->get($employee->id, collect()),
                    $permissions->get($employee->id, collect()),
                    $holidays->has($date->toDateString()),
                    $decisions->get($key),
                ));
            }
        }

        return $days;
    }

    /**
     * @param  Collection<int, Attendance>  $attendances
     * @param  Collection<int, LeaveRequestDetail>  $leaves
     * @param  Collection<int, PermissionRequestDetail>  $permissions
     * @return DaySummary
     */
    private function day(Employee $employee, CarbonImmutable $date, ?WorkSchedule $schedule, Collection $attendances, Collection $leaves, Collection $permissions, bool $isHoliday, ?OvertimeDecision $decision): array
    {
        $now = now()->toImmutable();
        $isWorkingDay = ! $isHoliday && ! in_array($date->dayOfWeek, config('omit.non_working_days'), true);
        $periods = $schedule ? $this->periods($schedule, $date) : [];
        $leave = $leaves->first(fn (LeaveRequestDetail $detail): bool => $this->leaveCovers($detail, $date));
        $pairs = $this->pairs($attendances);

        $summary = [
            'employee' => $employee,
            'date' => $date->toDateString(),
            'schedule' => $schedule?->name,
            'status' => DayStatus::Present,
            'is_working_day' => $isWorkingDay,
            'justification' => $isHoliday ? 'Jour férié' : null,
            'attendances' => $attendances->values(),
            'first_entry' => $attendances->firstWhere('type', AttendanceType::Entree)?->recorded_at->format('H:i'),
            'last_exit' => $attendances->reverse()->firstWhere('type', AttendanceType::Sortie)?->recorded_at->format('H:i'),
            'late_minutes' => 0,
            'early_departure_minutes' => 0,
            'overtime_minutes' => 0,
            'overtime_status' => null,
            'worked_minutes' => (int) $pairs->sum(fn (array $pair): int => $pair['in'] && $pair['out'] ? (int) $pair['in']->recorded_at->diffInMinutes($pair['out']->recorded_at) : 0),
            'expected_minutes' => 0,
            'incomplete' => false,
            'in_progress' => false,
            'missing_periods' => [],
        ];

        if (! $isWorkingDay || $periods === []) {
            $summary['status'] = $attendances->isEmpty() ? DayStatus::Repos : DayStatus::Present;

            return $summary;
        }

        $uncovered = [];
        $permissionCovered = [];
        foreach ($periods as $index => $period) {
            if ($leave !== null && $this->leaveCoversPeriod($leave, $date, $period['key'], count($periods) === 1)) {
                $summary['justification'] = $leave->leaveType->name;

                continue;
            }
            $permission = $permissions->first(fn (PermissionRequestDetail $detail): bool => $detail->start_at->lt($period['end']) && $detail->end_at->gt($period['start']));
            if ($permission !== null) {
                $summary['justification'] = 'Permission : '.$permission->categoryLabel();
                $permissionCovered[$index] = true;
            }
            $uncovered[$index] = $period;
        }

        if ($uncovered === []) {
            $summary['status'] = DayStatus::Conge;

            return $summary;
        }

        $summary['expected_minutes'] = (int) collect($uncovered)->sum(fn (array $period): int => (int) $period['start']->diffInMinutes($period['end']));
        $tolerance = $schedule->late_tolerance_minutes;
        $lastIndex = array_key_last($periods);
        $byPeriod = $pairs->groupBy(fn (array $pair): int => $this->periodIndex($periods, ($pair['in'] ?? $pair['out'])->recorded_at));

        foreach ($uncovered as $index => $period) {
            $periodPairs = $byPeriod->get($index, collect())->values();
            $justified = isset($permissionCovered[$index]);

            if ($periodPairs->isEmpty()) {
                if (! $justified && $now->gt($period['end'])) {
                    $summary['missing_periods'][] = $period['label'];
                }

                continue;
            }

            $entry = $periodPairs->first()['in'];
            $exit = $periodPairs->last()['out'];

            if ($periodPairs->contains(fn (array $pair): bool => $pair['in'] === null || ($pair['out'] === null && $pair !== $periodPairs->last()))) {
                $summary['incomplete'] = true;
            }
            if ($exit === null) {
                $nextPeriodStarted = isset($periods[$index + 1]) && $now->gte($periods[$index + 1]['start']);
                if ($date->lt($now->startOfDay()) || $nextPeriodStarted) {
                    $summary['incomplete'] = true;
                } else {
                    $summary['in_progress'] = true;
                }
            }

            if ($entry !== null && ! $justified) {
                $late = (int) floor($period['start']->diffInMinutes($entry->recorded_at, false));
                if ($late > $tolerance) {
                    $summary['late_minutes'] += $late;
                }
            }

            if ($exit !== null) {
                $early = (int) floor($exit->recorded_at->diffInMinutes($period['end'], false));
                if ($early > 0 && ! $justified) {
                    $summary['early_departure_minutes'] += $early;
                }
                if ($index === $lastIndex) {
                    $overtime = (int) floor($period['end']->diffInMinutes($exit->recorded_at, false));
                    if ($overtime >= (int) config('omit.pointage.overtime_threshold_minutes')) {
                        $summary['overtime_minutes'] = $overtime;
                        $summary['overtime_status'] = $decision?->status->value ?? 'en_attente';
                    }
                }
            }
        }

        $summary['status'] = match (true) {
            $attendances->isEmpty() && $permissionCovered !== [] && count($permissionCovered) === count($uncovered) => DayStatus::Permission,
            $attendances->isEmpty() && $this->notStartedYet($date, $uncovered, $tolerance, $now) => DayStatus::AVenir,
            $attendances->isEmpty() => DayStatus::Absent,
            $summary['incomplete'] => DayStatus::Incomplet,
            $summary['late_minutes'] > 0 => DayStatus::Retard,
            default => DayStatus::Present,
        };

        return $summary;
    }

    /**
     * Périodes travaillées de la journée : matin et après-midi, ou journée continue.
     *
     * @return list<Period>
     */
    private function periods(WorkSchedule $schedule, CarbonImmutable $date): array
    {
        $at = fn (string $time): CarbonImmutable => $date->setTimeFromTimeString($time);

        if ($schedule->isContinuous()) {
            return [['key' => 'journee', 'label' => 'Journée', 'start' => $at($schedule->morning_start), 'end' => $at($schedule->morning_end)]];
        }

        return [
            ['key' => 'matin', 'label' => 'Matin', 'start' => $at($schedule->morning_start), 'end' => $at($schedule->morning_end)],
            ['key' => 'apres_midi', 'label' => 'Après-midi', 'start' => $at($schedule->afternoon_start), 'end' => $at($schedule->afternoon_end)],
        ];
    }

    /**
     * Période d'un pointage : avant le milieu de la pause de midi, c'est le matin.
     *
     * @param  list<Period>  $periods
     */
    private function periodIndex(array $periods, DateTimeInterface $moment): int
    {
        if (count($periods) === 1) {
            return 0;
        }

        $middayBreak = $periods[0]['end']->addSeconds((int) ($periods[0]['end']->diffInSeconds($periods[1]['start']) / 2));

        return $moment < $middayBreak ? 0 : 1;
    }

    /**
     * Entrées et sorties appariées dans l'ordre : une entrée sans sortie, ou une sortie sans entrée, reste seule.
     *
     * @param  Collection<int, Attendance>  $attendances
     * @return Collection<int, array{in: ?Attendance, out: ?Attendance}>
     */
    private function pairs(Collection $attendances): Collection
    {
        $pairs = collect();
        $open = null;

        foreach ($attendances as $attendance) {
            if ($attendance->type === AttendanceType::Entree) {
                if ($open !== null) {
                    $pairs->push(['in' => $open, 'out' => null]);
                }
                $open = $attendance;
            } else {
                $pairs->push(['in' => $open, 'out' => $attendance]);
                $open = null;
            }
        }

        if ($open !== null) {
            $pairs->push(['in' => $open, 'out' => null]);
        }

        return $pairs;
    }

    /**
     * Aucun pointage, mais l'heure d'entrée (tolérance comprise) n'est pas encore passée.
     *
     * @param  array<int, Period>  $uncovered
     */
    private function notStartedYet(CarbonImmutable $date, array $uncovered, int $tolerance, CarbonImmutable $now): bool
    {
        return $date->gt($now->startOfDay()) || $now->lte(reset($uncovered)['start']->addMinutes($tolerance));
    }

    private function leaveCovers(LeaveRequestDetail $leave, CarbonImmutable $date): bool
    {
        $end = $leave->actual_end_date ?? $leave->end_date;

        return $leave->start_date->lte($date) && $end->gte($date);
    }

    /**
     * Demi-journées : un congé commençant l'après-midi laisse le matin travaillé, un congé finissant le matin laisse l'après-midi.
     */
    private function leaveCoversPeriod(LeaveRequestDetail $leave, CarbonImmutable $date, string $periodKey, bool $continuous): bool
    {
        if ($continuous) {
            return true;
        }
        if ($periodKey === 'matin' && $leave->starts_afternoon && $leave->start_date->isSameDay($date)) {
            return false;
        }

        return ! ($periodKey === 'apres_midi' && $leave->ends_morning && $leave->actual_end_date === null && $leave->end_date->isSameDay($date));
    }

    /**
     * @param  Collection<int, int>  $employeeIds
     * @return Collection<int, LeaveRequestDetail>
     */
    private function grantedLeaves(Collection $employeeIds, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return LeaveRequestDetail::query()
            ->with(['leaveType:id,name', 'request:id,employee_id'])
            ->whereHas('request', fn (Builder $request) => $request
                ->where('request_type', RequestType::Conge)
                ->whereIn('status', self::GRANTED)
                ->whereIn('employee_id', $employeeIds))
            ->whereDate('start_date', '<=', $to->toDateString())
            ->whereDate('end_date', '>=', $from->toDateString())
            ->get();
    }

    /**
     * @param  Collection<int, int>  $employeeIds
     * @return Collection<int, PermissionRequestDetail>
     */
    private function grantedPermissions(Collection $employeeIds, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return PermissionRequestDetail::query()
            ->with(['permissionType', 'request:id,employee_id'])
            ->whereHas('request', fn (Builder $request) => $request
                ->where('request_type', RequestType::Permission)
                ->whereIn('status', self::GRANTED)
                ->whereIn('employee_id', $employeeIds))
            ->where('start_at', '<', $to->addDay())
            ->where('end_at', '>', $from)
            ->get();
    }
}
