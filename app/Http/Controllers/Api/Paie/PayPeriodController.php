<?php

namespace App\Http\Controllers\Api\Paie;

use App\Enums\PayPeriodStatus;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Paie\OpenPayPeriodRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\PayPeriod;
use App\Models\PayVariable;
use App\Services\Paie\PayCalculatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PayPeriodController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        $periods = PayPeriod::query()
            ->withCount('payslips')
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get();

        return response()->json(['data' => $periods]);
    }

    public function show(PayPeriod $payPeriod): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        $payPeriod->load([
            'payslips.employee:id,matricule,nom,prenom',
            'payslips' => fn ($q) => $q->orderBy('employee_id'),
        ]);

        return response()->json(['data' => $payPeriod]);
    }

    public function store(OpenPayPeriodRequest $request): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        abort_if(
            PayPeriod::where('year', $request->validated('year'))
                ->where('month', $request->validated('month'))
                ->exists(),
            409,
            'Une période existe déjà pour ce mois.'
        );

        $period = PayPeriod::create($request->validated() + [
            'status' => PayPeriodStatus::Ouverte->value,
            'opened_by' => $request->user()->id,
        ]);

        AuditLog::record('pay_period.opened', $period, newValues: ['period' => $period->label()]);

        return response()->json(['data' => $period], 201);
    }

    public function calculate(PayPeriod $payPeriod, PayCalculatorService $calculator): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        abort_unless($payPeriod->status->canCalculate(), 422, 'Cette période ne peut pas être (re)calculée.');

        $count = $calculator->calculatePeriod($payPeriod);
        AuditLog::record('pay_period.calculated', $payPeriod, newValues: ['period' => $payPeriod->label(), 'bulletins' => $count]);

        return response()->json(['data' => $payPeriod->fresh(), 'bulletins_calculated' => $count]);
    }

    public function validate(PayPeriod $payPeriod): JsonResponse
    {
        Gate::authorize(PermissionName::ValidatePayroll->value);

        abort_unless($payPeriod->status->canValidate(), 422, 'La période doit être calculée avant validation.');

        $payPeriod->update([
            'status' => PayPeriodStatus::Validee->value,
            'validated_at' => now(),
            'validated_by' => request()->user()->id,
        ]);

        AuditLog::record('pay_period.validated', $payPeriod, newValues: ['period' => $payPeriod->label()]);

        return response()->json(['data' => $payPeriod->fresh()]);
    }

    public function charges(PayPeriod $payPeriod): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        $employees = Employee::query()
            ->where('status', 'actif')
            ->with(['department:id,name', 'payDossier'])
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get();

        $variables = PayVariable::query()
            ->where('pay_period_id', $payPeriod->id)
            ->with('item:id,code,name,type,is_cnaps_base,is_irsa_base')
            ->get()
            ->groupBy('employee_id');

        return response()->json([
            'data' => [
                'period' => $payPeriod,
                'employees' => $employees->map(fn (Employee $emp) => [
                    'id' => $emp->id,
                    'matricule' => $emp->matricule,
                    'nom' => $emp->nom,
                    'prenom' => $emp->prenom,
                    'position' => $emp->position,
                    'department' => $emp->department
                        ? ['id' => $emp->department->id, 'name' => $emp->department->name]
                        : null,
                    'pay_dossier' => $emp->payDossier,
                    'variables' => $variables->get($emp->id, collect())->values(),
                ]),
            ],
        ]);
    }

    public function close(PayPeriod $payPeriod): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        abort_unless($payPeriod->status->canClose(), 422, 'La période doit être validée avant clôture.');

        $payPeriod->update([
            'status' => PayPeriodStatus::Cloturee->value,
            'closed_at' => now(),
        ]);

        AuditLog::record('pay_period.closed', $payPeriod, newValues: ['period' => $payPeriod->label()]);

        return response()->json(['data' => $payPeriod->fresh()]);
    }
}
