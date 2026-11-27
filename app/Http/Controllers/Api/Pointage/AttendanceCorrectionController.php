<?php

namespace App\Http\Controllers\Api\Pointage;

use App\Enums\AttendanceType;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pointage\CorrectAttendanceRequest;
use App\Http\Resources\Pointage\AttendanceCorrectionResource;
use App\Http\Resources\Pointage\AttendanceResource;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Services\Pointage\AttendanceCorrector;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Seul l'Admin de sécurité corrige un pointage, avec motif et traçabilité complète (section 5.3).
 */
class AttendanceCorrectionController extends Controller
{
    public function __construct(private readonly AttendanceCorrector $corrector) {}

    /**
     * Corrections d'un agent, des plus récentes aux plus anciennes.
     */
    public function index(Request $request, Employee $employee): AnonymousResourceCollection
    {
        abort_unless(
            $request->user()->hasPermission(PermissionName::CorrectAttendance) || $request->user()->hasPermission(PermissionName::ViewAttendanceReports),
            403
        );

        return AttendanceCorrectionResource::collection(
            AttendanceCorrection::query()
                ->whereHas('attendance', fn ($query) => $query->where('employee_id', $employee->id))
                ->with('author')
                ->latest('id')
                ->limit(100)
                ->get()
        );
    }

    public function store(CorrectAttendanceRequest $request): JsonResponse
    {
        $attendance = $this->corrector->add(
            Employee::findOrFail($request->integer('employee_id')),
            CarbonImmutable::parse($request->string('recorded_at')->toString()),
            AttendanceType::from($request->string('type')->toString()),
            $request->string('reason')->trim()->toString(),
            $request->user(),
        );

        return AttendanceResource::make($attendance)->response()->setStatusCode(201);
    }

    public function update(CorrectAttendanceRequest $request, Attendance $attendance): AttendanceResource
    {
        return AttendanceResource::make($this->corrector->modify(
            $attendance,
            CarbonImmutable::parse($request->string('recorded_at')->toString()),
            AttendanceType::from($request->string('type')->toString()),
            $request->string('reason')->trim()->toString(),
            $request->user(),
        ));
    }

    public function destroy(Request $request, Attendance $attendance): JsonResponse
    {
        Gate::authorize(PermissionName::CorrectAttendance->value);

        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $this->corrector->cancel($attendance, $data['reason'], $request->user());

        return response()->json(['message' => 'Pointage annulé. Il reste visible dans l\'historique des corrections.']);
    }
}
