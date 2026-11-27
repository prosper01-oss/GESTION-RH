<?php

namespace App\Http\Controllers\Api\Paie;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Payslip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PayslipController extends Controller
{
    public function show(Payslip $payslip): JsonResponse
    {
        $user = request()->user();

        // Un employé peut voir uniquement ses propres bulletins
        if (! $user->hasPermission(PermissionName::ManagePayroll) && ! $user->hasPermission(PermissionName::ValidatePayroll)) {
            Gate::authorize(PermissionName::ViewPayslips->value);
            abort_unless(
                $user->employee_id === $payslip->employee_id,
                403,
                'Vous ne pouvez consulter que vos propres bulletins.'
            );
        }

        $payslip->load([
            'employee.department:id,name',
            'employee.payDossier',
            'period:id,year,month',
            'lines',
        ]);

        return response()->json(['data' => $payslip]);
    }

    /**
     * Mes bulletins (espace employé).
     */
    public function mine(Request $request): JsonResponse
    {
        Gate::authorize(PermissionName::ViewPayslips->value);

        $employee = $request->user()->employee;
        abort_if($employee === null, 422, 'Aucune fiche employé liée à ce compte.');

        $payslips = Payslip::query()
            ->where('employee_id', $employee->id)
            ->with('period:id,year,month,status')
            ->orderByDesc('pay_period_id')
            ->get();

        return response()->json(['data' => $payslips]);
    }
}
