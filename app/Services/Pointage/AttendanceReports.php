<?php

namespace App\Services\Pointage;

use App\Enums\AttendanceType;
use App\Enums\BadgeStatus;
use App\Enums\DayStatus;
use App\Enums\EmployeeStatus;
use App\Enums\ScanOutcome;
use App\Models\Attendance;
use App\Models\Badge;
use App\Models\BadgeScan;
use App\Models\Department;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Rapports du module Admin de sécurité (section 6.2). Chaque rapport a la même forme :
 * titre, lignes de synthèse, en-têtes et lignes, pour l'écran comme pour les exports PDF et Excel.
 *
 * @phpstan-type Report array{title: string, summary: list<string>, headers: list<string>, rows: list<list<string|int|float|null>>, filename: string}
 * @phpstan-type Filters array{from: CarbonImmutable, to: CarbonImmutable, department_id: ?int, employee_id: ?int, outcome?: ?string, state?: ?string}
 */
class AttendanceReports
{
    /**
     * Le journal des accès est plafonné pour rester lisible et exportable.
     */
    public const MAX_ACCESS_ROWS = 5000;

    public function __construct(private AttendanceDayCalculator $calculator) {}

    /**
     * Présence journalière : entrées et sorties de chaque agent, par service.
     *
     * @param  Filters  $filters
     * @return Report
     */
    public function daily(array $filters): array
    {
        $date = $filters['from'];
        $days = $this->calculator->compute($this->employees($filters), $date, $date)
            ->sortBy(fn (array $day): string => ($day['employee']->department?->name ?? '').'|'.$day['employee']->nom.'|'.$day['employee']->prenom)
            ->values();
        $counts = $days->countBy(fn (array $day): string => $day['status']->value);

        return [
            'title' => 'Présence journalière du '.$date->format('d/m/Y'),
            'summary' => [
                $this->scope($filters),
                sprintf('%d agent(s) · présents : %d · en retard : %d · incomplets : %d · absents : %d · congé ou permission : %d',
                    $days->count(),
                    ($counts['present'] ?? 0) + ($counts['retard'] ?? 0) + ($counts['incomplet'] ?? 0),
                    $counts['retard'] ?? 0,
                    $counts['incomplet'] ?? 0,
                    $counts['absent'] ?? 0,
                    ($counts['conge'] ?? 0) + ($counts['permission'] ?? 0)),
            ],
            'headers' => ['Service', 'Matricule', 'Agent', 'Horaire', 'Entrées et sorties', 'Retard', 'Départ anticipé', 'Heures sup.', 'Situation', 'Justification'],
            'rows' => $days->map(fn (array $day): array => [
                $day['employee']->department?->name,
                $day['employee']->matricule,
                $this->name($day['employee']),
                $day['schedule'],
                $day['attendances']->map(fn (Attendance $attendance): string => ($attendance->type === AttendanceType::Entree ? 'E ' : 'S ').$attendance->recorded_at->format('H:i'))->implode(' · ') ?: null,
                $this->minutes($day['late_minutes']),
                $this->minutes($day['early_departure_minutes']),
                $this->minutes($day['overtime_minutes']),
                $day['status']->label(),
                $day['justification'],
            ])->all(),
            'filename' => 'presence-'.$date->format('Ymd'),
        ];
    }

    /**
     * Retards et absences : cumul par agent sur la période, avec le détail des journées concernées.
     *
     * @param  Filters  $filters
     * @return Report
     */
    public function lateAndAbsences(array $filters): array
    {
        $byEmployee = $this->calculator->compute($this->employees($filters), $filters['from'], $filters['to'])
            ->groupBy(fn (array $day): int => $day['employee']->id)
            ->map(function (Collection $days): array {
                $incidents = $days->filter(fn (array $day): bool => $day['late_minutes'] > 0 || $day['status'] === DayStatus::Absent || $day['incomplete'] || $day['early_departure_minutes'] > 0);

                return [
                    'employee' => $days->first()['employee'],
                    'late_days' => $days->where('late_minutes', '>', 0)->count(),
                    'late_minutes' => $days->sum('late_minutes'),
                    'absent_days' => $days->filter(fn (array $day): bool => $day['status'] === DayStatus::Absent)->count(),
                    'incomplete_days' => $days->where('incomplete', true)->count(),
                    'early_minutes' => $days->sum('early_departure_minutes'),
                    'detail' => $incidents->map(fn (array $day): string => CarbonImmutable::parse($day['date'])->format('d/m').' '.$this->incident($day))->implode(' ; '),
                    'has_incident' => $incidents->isNotEmpty(),
                ];
            })
            ->filter(fn (array $row): bool => $row['has_incident'])
            ->sortBy(fn (array $row): string => ($row['employee']->department?->name ?? '').'|'.$row['employee']->nom)
            ->values();

        return [
            'title' => 'Retards et absences',
            'summary' => [
                $this->period($filters).' · '.$this->scope($filters),
                sprintf('%d agent(s) concerné(s) · %d jour(s) de retard (%s) · %d jour(s) d\'absence · %d journée(s) incomplète(s)',
                    $byEmployee->count(),
                    $byEmployee->sum('late_days'),
                    $this->minutes($byEmployee->sum('late_minutes')) ?? '0 min',
                    $byEmployee->sum('absent_days'),
                    $byEmployee->sum('incomplete_days')),
            ],
            'headers' => ['Service', 'Matricule', 'Agent', 'Jours de retard', 'Cumul des retards', "Jours d'absence", 'Journées incomplètes', 'Départs anticipés', 'Détail'],
            'rows' => $byEmployee->map(fn (array $row): array => [
                $row['employee']->department?->name,
                $row['employee']->matricule,
                $this->name($row['employee']),
                $row['late_days'],
                $this->minutes($row['late_minutes']),
                $row['absent_days'],
                $row['incomplete_days'],
                $this->minutes($row['early_minutes']),
                $row['detail'],
            ])->all(),
            'filename' => 'retards-absences-'.$filters['from']->format('Ymd').'-'.$filters['to']->format('Ymd'),
        ];
    }

    /**
     * Heures travaillées par agent, comparées aux heures prévues.
     *
     * @param  Filters  $filters
     * @return Report
     */
    public function workedHours(array $filters): array
    {
        $rows = $this->calculator->compute($this->employees($filters), $filters['from'], $filters['to'])
            ->groupBy(fn (array $day): int => $day['employee']->id)
            ->map(fn (Collection $days): array => [
                'employee' => $days->first()['employee'],
                'days_worked' => $days->filter(fn (array $day): bool => $day['attendances']->isNotEmpty())->count(),
                'expected' => $days->sum('expected_minutes'),
                'worked' => $days->sum('worked_minutes'),
                'overtime_validated' => $days->where('overtime_status', 'validee')->sum('overtime_minutes'),
                'overtime_pending' => $days->where('overtime_status', 'en_attente')->sum('overtime_minutes'),
            ])
            ->sortBy(fn (array $row): string => ($row['employee']->department?->name ?? '').'|'.$row['employee']->nom)
            ->values();

        return [
            'title' => 'Heures travaillées',
            'summary' => [
                $this->period($filters).' · '.$this->scope($filters),
                sprintf('Total : %s travaillées pour %s prévues · heures sup. validées : %s',
                    $this->minutes($rows->sum('worked')) ?? '0 min',
                    $this->minutes($rows->sum('expected')) ?? '0 min',
                    $this->minutes($rows->sum('overtime_validated')) ?? '0 min'),
            ],
            'headers' => ['Service', 'Matricule', 'Agent', 'Jours pointés', 'Heures prévues', 'Heures travaillées', 'Écart', 'Heures sup. validées', 'Heures sup. à valider'],
            'rows' => $rows->map(fn (array $row): array => [
                $row['employee']->department?->name,
                $row['employee']->matricule,
                $this->name($row['employee']),
                $row['days_worked'],
                $this->minutes($row['expected']),
                $this->minutes($row['worked']),
                $this->signedMinutes($row['worked'] - $row['expected']),
                $this->minutes($row['overtime_validated']),
                $this->minutes($row['overtime_pending']),
            ])->all(),
            'filename' => 'heures-travaillees-'.$filters['from']->format('Ymd').'-'.$filters['to']->format('Ymd'),
        ];
    }

    /**
     * Journal des accès : toutes les présentations de badge, acceptées et refusées.
     *
     * @param  Filters  $filters
     * @return Report
     */
    public function accessLog(array $filters): array
    {
        $query = BadgeScan::query()
            ->with(['employee.department', 'scanner'])
            ->where('created_at', '>=', $filters['from']->startOfDay())
            ->where('created_at', '<', $filters['to']->addDay()->startOfDay())
            ->when($filters['employee_id'], fn (Builder $query, int $id) => $query->where('employee_id', $id))
            ->when($filters['department_id'], fn (Builder $query, int $id) => $query->whereHas('employee', fn (Builder $employees) => $employees->where('department_id', $id)))
            ->when($filters['outcome'] ?? null, fn (Builder $query, string $outcome) => $outcome === 'refuse'
                ? $query->whereNotIn('outcome', [ScanOutcome::Accepte, ScanOutcome::DejaPointe])
                : $query->where('outcome', $outcome));

        $total = (clone $query)->count();
        $refused = (clone $query)->whereNotIn('outcome', [ScanOutcome::Accepte, ScanOutcome::DejaPointe])->count();
        $scans = $query->latest('created_at')->latest('id')->limit(self::MAX_ACCESS_ROWS)->get();

        return [
            'title' => 'Journal des accès',
            'summary' => array_values(array_filter([
                $this->period($filters).' · '.$this->scope($filters),
                sprintf('%d présentation(s) de badge, dont %d refusée(s)', $total, $refused),
                $total > self::MAX_ACCESS_ROWS ? 'Seules les '.self::MAX_ACCESS_ROWS.' plus récentes sont listées : réduisez la période.' : null,
            ])),
            'headers' => ['Date', 'Heure', 'Matricule', 'Agent', 'Service', 'Résultat', 'Poste (opérateur)'],
            'rows' => $scans->map(fn (BadgeScan $scan): array => [
                $scan->created_at->format('d/m/Y'),
                $scan->created_at->format('H:i:s'),
                $scan->employee?->matricule,
                $scan->employee ? $this->name($scan->employee) : 'Badge non reconnu',
                $scan->employee?->department?->name,
                $scan->outcome->label(),
                $scan->scanner?->name,
            ])->all(),
            'filename' => 'journal-acces-'.$filters['from']->format('Ymd').'-'.$filters['to']->format('Ymd'),
        ];
    }

    /**
     * État des badges : actifs, à renouveler, expirés, perdus ou désactivés, et agents sans badge.
     *
     * @param  Filters  $filters
     * @return Report
     */
    public function badgeStates(array $filters): array
    {
        $badges = Badge::query()
            ->with('employee.department')
            ->where('status', '!=', BadgeStatus::Remplace)
            ->whereHas('employee', fn (Builder $employees) => $this->scopeEmployees($employees, $filters))
            ->get();

        $withoutBadge = $this->employees($filters)
            ->reject(fn (Employee $employee): bool => $badges->contains(fn (Badge $badge): bool => $badge->employee_id === $employee->id && $badge->status === BadgeStatus::Actif))
            ->map(fn (Employee $employee): array => ['employee' => $employee, 'state' => 'sans', 'label' => 'Aucun badge actif', 'badge' => null]);

        $entries = $badges
            ->map(fn (Badge $badge): array => ['employee' => $badge->employee, 'state' => $this->badgeState($badge), 'label' => $this->badgeStateLabel($badge), 'badge' => $badge])
            ->concat($withoutBadge)
            ->when($filters['state'] ?? null, fn (Collection $entries, string $state) => $entries->where('state', $state))
            ->sortBy(fn (array $entry): string => ($entry['employee']->department?->name ?? '').'|'.$entry['employee']->nom.'|'.$entry['state'])
            ->values();
        $counts = $entries->countBy('state');

        return [
            'title' => 'État des badges au '.now()->format('d/m/Y'),
            'summary' => [
                $this->scope($filters),
                sprintf('Actifs : %d · à renouveler : %d · expirés : %d · perdus : %d · désactivés : %d · agents sans badge : %d',
                    $counts['actif'] ?? 0, $counts['a_renouveler'] ?? 0, $counts['expire'] ?? 0, $counts['perdu'] ?? 0, $counts['desactive'] ?? 0, $counts['sans'] ?? 0),
            ],
            'headers' => ['Service', 'Matricule', 'Agent', 'État', 'Émis le', 'Expire le', 'Désactivé le', 'Motif'],
            'rows' => $entries->map(fn (array $entry): array => [
                $entry['employee']->department?->name,
                $entry['employee']->matricule,
                $this->name($entry['employee']),
                $entry['label'],
                $entry['badge']?->issued_on->format('d/m/Y'),
                $entry['badge']?->expires_on->format('d/m/Y'),
                $entry['badge']?->deactivated_at?->format('d/m/Y'),
                $entry['badge']?->deactivation_reason,
            ])->all(),
            'filename' => 'etat-badges-'.now()->format('Ymd'),
        ];
    }

    public function badgeState(Badge $badge): string
    {
        return match (true) {
            $badge->status === BadgeStatus::Perdu => 'perdu',
            $badge->status !== BadgeStatus::Actif => 'desactive',
            $badge->isExpired() => 'expire',
            $badge->expiresSoon() => 'a_renouveler',
            default => 'actif',
        };
    }

    private function badgeStateLabel(Badge $badge): string
    {
        return match ($this->badgeState($badge)) {
            'expire' => 'Expiré',
            'a_renouveler' => 'À renouveler',
            default => $badge->status->label(),
        };
    }

    /**
     * Agents actifs du périmètre demandé.
     *
     * @param  Filters  $filters
     * @return Collection<int, Employee>
     */
    private function employees(array $filters): Collection
    {
        return $this->scopeEmployees(Employee::query()->with(['department', 'workSchedule']), $filters)
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get();
    }

    /**
     * @param  Builder<Employee>  $query
     * @param  Filters  $filters
     * @return Builder<Employee>
     */
    private function scopeEmployees(Builder $query, array $filters): Builder
    {
        return $query
            ->where('status', EmployeeStatus::Actif)
            ->when($filters['department_id'], fn (Builder $query, int $id) => $query->where('department_id', $id))
            ->when($filters['employee_id'], fn (Builder $query, int $id) => $query->whereKey($id));
    }

    /**
     * @param  array<string, mixed>  $day
     */
    private function incident(array $day): string
    {
        return collect([
            $day['status'] === DayStatus::Absent ? 'absent' : null,
            $day['late_minutes'] > 0 ? 'retard '.$this->minutes($day['late_minutes']) : null,
            $day['incomplete'] ? 'incomplet' : null,
            $day['early_departure_minutes'] > 0 ? 'départ anticipé '.$this->minutes($day['early_departure_minutes']) : null,
        ])->filter()->implode(', ');
    }

    /**
     * @param  Filters  $filters
     */
    private function scope(array $filters): string
    {
        if ($filters['employee_id']) {
            $employee = Employee::find($filters['employee_id']);

            return 'Agent : '.($employee ? $this->name($employee).' ('.$employee->matricule.')' : '—');
        }

        return $filters['department_id'] ? 'Service : '.Department::find($filters['department_id'])?->name : 'Tous les services';
    }

    /**
     * @param  Filters  $filters
     */
    private function period(array $filters): string
    {
        return 'Du '.$filters['from']->format('d/m/Y').' au '.$filters['to']->format('d/m/Y');
    }

    private function name(Employee $employee): string
    {
        return mb_strtoupper($employee->nom).' '.$employee->prenom;
    }

    private function minutes(int $minutes): ?string
    {
        if ($minutes <= 0) {
            return null;
        }

        return $minutes >= 60 ? sprintf('%d h %02d', intdiv($minutes, 60), $minutes % 60) : "{$minutes} min";
    }

    private function signedMinutes(int $minutes): string
    {
        if ($minutes === 0) {
            return '0';
        }

        return ($minutes > 0 ? '+' : '−').$this->minutes(abs($minutes));
    }
}
