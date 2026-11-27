<?php

namespace App\Http\Controllers\Api\Pointage;

use App\Enums\OvertimeStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pointage\AttendanceDayResource;
use App\Models\Employee;
use App\Services\Pointage\OvertimeApprover;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Heures supplémentaires à valider par la hiérarchie (section 5.2).
 */
class OvertimeController extends Controller
{
    public function __construct(private readonly OvertimeApprover $approver) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        abort_if($from->diffInDays($to) > 62, 422, 'La période ne peut pas dépasser 62 jours.');

        return response()->json(['data' => AttendanceDayResource::collection($this->approver->daysFor($request->user(), $from, $to))]);
    }

    public function decide(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'status' => ['required', Rule::enum(OvertimeStatus::class)],
            'comment' => ['nullable', 'string', 'max:255'],
        ]);

        $decision = $this->approver->decide(
            $request->user(),
            Employee::findOrFail($data['employee_id']),
            CarbonImmutable::parse($data['work_date']),
            OvertimeStatus::from($data['status']),
            $data['comment'] ?? null,
        );

        return response()->json(['message' => 'Heures supplémentaires '.mb_strtolower($decision->status->label()).'.', 'data' => $decision]);
    }
}
