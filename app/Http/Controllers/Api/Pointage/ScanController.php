<?php

namespace App\Http\Controllers\Api\Pointage;

use App\Enums\AttendanceType;
use App\Enums\EmployeeStatus;
use App\Enums\PermissionName;
use App\Enums\ScanOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pointage\ManualAttendanceRequest;
use App\Http\Resources\Pointage\AttendanceResource;
use App\Http\Resources\Pointage\PointageEmployeeResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Services\Pointage\AttendanceRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Poste d'accueil : scan des badges, saisie manuelle et pointages du jour (section 5).
 */
class ScanController extends Controller
{
    public function __construct(private readonly AttendanceRecorder $recorder) {}

    /**
     * Lecture d'un badge. Une tentative refusée répond 200 avec ok = false : c'est un résultat attendu, pas une erreur.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize(PermissionName::RecordAttendance->value);

        $data = $request->validate(['code' => ['required', 'string', 'max:255']]);

        ['outcome' => $outcome, 'employee' => $employee, 'attendance' => $attendance] = $this->recorder->scan($data['code'], $request->user());

        return response()->json([
            'ok' => $outcome === ScanOutcome::Accepte,
            'outcome' => $outcome->value,
            'message' => $outcome->label(),
            'employee' => $employee ? PointageEmployeeResource::make($employee->loadMissing('department')) : null,
            'attendance' => $attendance ? AttendanceResource::make($attendance) : null,
        ]);
    }

    public function manual(ManualAttendanceRequest $request): JsonResponse
    {
        $employee = Employee::with('department')->findOrFail($request->integer('employee_id'));
        $type = $request->filled('type') ? AttendanceType::from($request->string('type')->toString()) : null;

        $attendance = $this->recorder->recordManually($employee, $request->string('reason')->trim()->toString(), $request->user(), $type);

        return response()->json([
            'ok' => true,
            'message' => 'Pointage enregistré',
            'employee' => PointageEmployeeResource::make($employee),
            'attendance' => AttendanceResource::make($attendance),
        ], 201);
    }

    /**
     * Derniers pointages du jour, pour l'écran du poste d'accueil.
     */
    public function today(): AnonymousResourceCollection
    {
        abort_unless(Gate::any([PermissionName::RecordAttendance->value, PermissionName::ViewDailyAttendance->value]), 403);

        return AttendanceResource::collection(
            Attendance::query()
                ->valid()
                ->with(['employee.department', 'recorder'])
                ->whereDate('work_date', today())
                ->latest('recorded_at')
                ->latest('id')
                ->limit(30)
                ->get()
        );
    }

    /**
     * Recherche d'un agent pour la saisie manuelle (badge oublié).
     */
    public function employees(Request $request): AnonymousResourceCollection
    {
        Gate::authorize(PermissionName::RecordAttendance->value);

        $data = $request->validate(['search' => ['required', 'string', 'min:2', 'max:100']]);

        return PointageEmployeeResource::collection(
            Employee::query()
                ->with('department')
                ->where('status', EmployeeStatus::Actif)
                ->search($data['search'])
                ->orderBy('nom')
                ->orderBy('prenom')
                ->limit(15)
                ->get()
        );
    }

    /**
     * Photo affichée au poste d'accueil pour vérifier l'identité de l'agent.
     */
    public function photo(Employee $employee): StreamedResponse
    {
        abort_unless(
            request()->user()->hasPermission(PermissionName::RecordAttendance) || request()->user()->hasPermission(PermissionName::ManageBadges),
            403
        );
        abort_if($employee->photo_path === null || ! Storage::exists($employee->photo_path), 404, "Cet agent n'a pas de photo.");

        return Storage::response($employee->photo_path);
    }
}
