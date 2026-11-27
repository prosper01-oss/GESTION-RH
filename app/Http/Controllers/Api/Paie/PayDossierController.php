<?php

namespace App\Http\Controllers\Api\Paie;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Paie\SavePayDossierRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\PayDossier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PayDossierController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        $search = $request->string('search')->toString();
        $deptId = $request->integer('department_id') ?: null;

        $employees = Employee::query()
            ->with(['department:id,name', 'payDossier'])
            ->where('status', 'actif')
            ->when($search, fn ($q) => $q->where(fn ($q2) => $q2
                ->where('nom', 'like', "%{$search}%")
                ->orWhere('prenom', 'like', "%{$search}%")
                ->orWhere('matricule', 'like', "%{$search}%")))
            ->when($deptId, fn ($q) => $q->where('department_id', $deptId))
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get();

        return response()->json(['data' => $employees->map(fn (Employee $emp) => [
            'id' => $emp->id,
            'matricule' => $emp->matricule,
            'nom' => $emp->nom,
            'prenom' => $emp->prenom,
            'position' => $emp->position,
            'department' => $emp->department ? ['id' => $emp->department->id, 'name' => $emp->department->name] : null,
            'pay_dossier' => $emp->payDossier,
        ])]);
    }

    public function show(Employee $employee): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        $dossier = $employee->payDossier;

        return response()->json(['data' => $dossier]);
    }

    public function upsert(SavePayDossierRequest $request, Employee $employee): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        $dossier = $employee->payDossier;
        $old = $dossier?->only(array_keys($request->validated()));

        if ($dossier === null) {
            $dossier = PayDossier::create($request->validated() + ['employee_id' => $employee->id]);
            AuditLog::record('pay_dossier.created', $dossier, newValues: $request->validated());
        } else {
            $dossier->update($request->validated());
            AuditLog::record('pay_dossier.updated', $dossier, $old, $request->validated());
        }

        return response()->json(['data' => $dossier->fresh()]);
    }
}
