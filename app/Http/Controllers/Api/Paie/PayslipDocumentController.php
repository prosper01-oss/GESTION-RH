<?php

namespace App\Http\Controllers\Api\Paie;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Payslip;
use App\Services\Paie\PayslipDocumentService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PayslipDocumentController extends Controller
{
    public function __construct(private readonly PayslipDocumentService $service) {}

    public function download(Payslip $payslip): Response
    {
        $user = request()->user();

        if (! $user->hasPermission(PermissionName::ManagePayroll) && ! $user->hasPermission(PermissionName::ValidatePayroll)) {
            Gate::authorize(PermissionName::ViewPayslips->value);
            abort_unless(
                $user->employee_id === $payslip->employee_id,
                403,
                'Vous ne pouvez télécharger que vos propres bulletins.'
            );
        }

        return $this->service->download($payslip);
    }
}
