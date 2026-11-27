<?php

namespace App\Http\Controllers\Api\Pointage;

use App\Enums\DayStatus;
use App\Enums\EmployeeStatus;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pointage\AttendanceDayResource;
use App\Models\Employee;
use App\Services\Pointage\AttendanceDayCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Présence journalière et historique d'un agent : retards, absences, départs anticipés, heures supplémentaires.
 */
class AttendanceDayController extends Controller
{
    public function __construct(private readonly AttendanceDayCalculator $calculator) {}

    /**
     * Bilan de tous les agents actifs pour une journée. L'agent de sécurité ne consulte que le jour même (section 7).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $seesAllDays = $user->hasPermission(PermissionName::ViewAttendanceReports);
        abort_unless($seesAllDays || $user->hasPermission(PermissionName::ViewDailyAttendance), 403);

        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'department_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(DayStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $date = CarbonImmutable::parse($filters['date'] ?? today());
        abort_unless($seesAllDays || $date->isToday(), 403, 'Vous ne pouvez consulter que la présence du jour.');

        $employees = Employee::query()
            ->where('status', EmployeeStatus::Actif)
            ->when($filters['department_id'] ?? null, fn ($query, int $departmentId) => $query->where('department_id', $departmentId))
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->search($search))
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get();

        $days = $this->calculator->compute($employees, $date, $date);
        $counts = $days->countBy(fn (array $day): string => $day['status']->value);

        if ($filters['status'] ?? null) {
            $days = $days->filter(fn (array $day): bool => $day['status']->value === $filters['status'])->values();
        }

        return response()->json([
            'date' => $date->toDateString(),
            'counts' => [
                'total' => $employees->count(),
                'present' => ($counts[DayStatus::Present->value] ?? 0) + ($counts[DayStatus::Retard->value] ?? 0) + ($counts[DayStatus::Incomplet->value] ?? 0),
                'retard' => $counts[DayStatus::Retard->value] ?? 0,
                'incomplet' => $counts[DayStatus::Incomplet->value] ?? 0,
                'absent' => $counts[DayStatus::Absent->value] ?? 0,
                'justifie' => ($counts[DayStatus::Conge->value] ?? 0) + ($counts[DayStatus::Permission->value] ?? 0),
                'a_venir' => $counts[DayStatus::AVenir->value] ?? 0,
            ],
            'data' => AttendanceDayResource::collection($days),
        ]);
    }

    /**
     * Journées d'un agent sur une période (au plus 62 jours).
     */
    public function employee(Request $request, Employee $employee): JsonResponse
    {
        abort_unless(
            $request->user()->hasPermission(PermissionName::ViewAttendanceReports) || $request->user()->hasPermission(PermissionName::CorrectAttendance),
            403
        );

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        abort_if($from->diffInDays($to) > 62, 422, 'La période ne peut pas dépasser 62 jours.');

        $days = $this->calculator->compute(collect([$employee]), $from, $to);

        return response()->json([
            'employee' => $employee->only(['id', 'matricule', 'nom', 'prenom']),
            'totals' => [
                'late_minutes' => $days->sum('late_minutes'),
                'late_days' => $days->where('late_minutes', '>', 0)->count(),
                'absent_days' => $days->filter(fn (array $day): bool => $day['status'] === DayStatus::Absent)->count(),
                'incomplete_days' => $days->where('incomplete', true)->count(),
                'early_departure_minutes' => $days->sum('early_departure_minutes'),
                'overtime_minutes' => $days->sum('overtime_minutes'),
                'worked_minutes' => $days->sum('worked_minutes'),
                'expected_minutes' => $days->sum('expected_minutes'),
            ],
            'data' => AttendanceDayResource::collection($days),
        ]);
    }
}
