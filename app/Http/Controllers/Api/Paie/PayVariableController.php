<?php

namespace App\Http\Controllers\Api\Paie;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Paie\SavePayVariableRequest;
use App\Models\PayPeriod;
use App\Models\PayVariable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PayVariableController extends Controller
{
    public function index(PayPeriod $payPeriod): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        $variables = $payPeriod->variables()
            ->with('employee:id,matricule,nom,prenom', 'item:id,code,name,type')
            ->get();

        return response()->json(['data' => $variables]);
    }

    public function store(SavePayVariableRequest $request, PayPeriod $payPeriod): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        abort_unless($payPeriod->status->canAddVariables(), 422, 'La période est clôturée ou validée.');

        DB::transaction(function () use ($request, $payPeriod): void {
            foreach ($request->validated('variables') as $row) {
                PayVariable::updateOrCreate(
                    [
                        'pay_period_id' => $payPeriod->id,
                        'employee_id' => $row['employee_id'],
                        'pay_item_id' => $row['pay_item_id'],
                    ],
                    [
                        'amount' => $row['amount'],
                        'notes' => $row['notes'] ?? null,
                        'created_by' => $request->user()->id,
                    ],
                );
            }
        });

        return response()->json(['data' => $payPeriod->variables()->with('employee:id,matricule,nom,prenom', 'item:id,code,name,type')->get()]);
    }

    public function destroy(PayPeriod $payPeriod, PayVariable $payVariable): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        abort_unless($payPeriod->status->canAddVariables(), 422, 'La période est clôturée ou validée.');
        abort_unless($payVariable->pay_period_id === $payPeriod->id, 404);

        $payVariable->delete();

        return response()->json(null, 204);
    }
}
