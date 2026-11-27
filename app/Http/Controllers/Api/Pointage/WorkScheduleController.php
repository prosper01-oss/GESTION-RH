<?php

namespace App\Http\Controllers\Api\Pointage;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pointage\SaveWorkScheduleRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\WorkSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Profils d'horaire, modifiables par l'Admin de sécurité sans intervention du développeur (section 3.3).
 */
class WorkScheduleController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize(PermissionName::ManageWorkSchedules->value);

        return response()->json(['data' => WorkSchedule::query()->withCount('employees')->orderByDesc('is_default')->orderBy('name')->get()]);
    }

    public function store(SaveWorkScheduleRequest $request): JsonResponse
    {
        $schedule = DB::transaction(function () use ($request): WorkSchedule {
            $schedule = WorkSchedule::create($request->validated());
            $this->keepSingleDefault($schedule);

            return $schedule;
        });

        AuditLog::record('work_schedule.created', $schedule, newValues: $request->validated());

        return response()->json(['data' => $schedule->loadCount('employees')], 201);
    }

    public function update(SaveWorkScheduleRequest $request, WorkSchedule $workSchedule): JsonResponse
    {
        $data = $request->validated() + ['afternoon_start' => null, 'afternoon_end' => null];

        if ($workSchedule->is_default && array_key_exists('is_default', $data) && ! $data['is_default']) {
            abort(422, 'Désignez un autre profil par défaut avant de retirer celui-ci.');
        }

        $old = $workSchedule->only(array_keys($data));
        DB::transaction(function () use ($workSchedule, $data): void {
            $workSchedule->update($data);
            $this->keepSingleDefault($workSchedule);
        });

        AuditLog::record('work_schedule.updated', $workSchedule, $old, $data);

        return response()->json(['data' => $workSchedule->fresh()->loadCount('employees')]);
    }

    /**
     * Affecte un profil aux agents choisis, ou à tous les agents d'un service.
     */
    public function assign(Request $request, WorkSchedule $workSchedule): JsonResponse
    {
        Gate::authorize(PermissionName::ManageWorkSchedules->value);

        $data = $request->validate([
            'employee_ids' => ['required_without:department_id', 'array', 'max:500'],
            'employee_ids.*' => ['integer', Rule::exists('employees', 'id')],
            'department_id' => ['required_without:employee_ids', 'nullable', 'integer', Rule::exists('departments', 'id')],
        ]);

        $count = Employee::query()
            ->when($data['employee_ids'] ?? null, fn ($query, array $ids) => $query->whereIn('id', $ids))
            ->when($data['department_id'] ?? null, fn ($query, int $departmentId) => $query->where('department_id', $departmentId))
            ->update(['work_schedule_id' => $workSchedule->id]);

        AuditLog::record('work_schedule.assigned', $workSchedule, newValues: $data + ['count' => $count]);

        return response()->json(['message' => "{$count} agent(s) affecté(s) au profil « {$workSchedule->name} ».", 'count' => $count]);
    }

    private function keepSingleDefault(WorkSchedule $schedule): void
    {
        if ($schedule->is_default) {
            WorkSchedule::whereKeyNot($schedule->id)->update(['is_default' => false]);
        }
    }
}
