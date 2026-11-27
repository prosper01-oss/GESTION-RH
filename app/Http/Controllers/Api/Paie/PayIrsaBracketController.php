<?php

namespace App\Http\Controllers\Api\Paie;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Paie\SavePayIrsaBracketRequest;
use App\Models\AuditLog;
use App\Models\PayIrsaBracket;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PayIrsaBracketController extends Controller
{
    /**
     * Tous les barèmes, groupés par date d'effet décroissante.
     */
    public function index(): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePaySettings->value);

        $brackets = PayIrsaBracket::query()
            ->with('createdBy:id,name')
            ->orderByDesc('effective_from')
            ->orderBy('min_amount')
            ->get()
            ->groupBy('effective_from');

        return response()->json(['data' => $brackets]);
    }

    /**
     * Remplace ou crée le barème pour une date d'effet donnée.
     */
    public function store(SavePayIrsaBracketRequest $request): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePaySettings->value);

        $effectiveFrom = $request->validated('effective_from');

        DB::transaction(function () use ($request, $effectiveFrom): void {
            PayIrsaBracket::where('effective_from', $effectiveFrom)->delete();

            foreach ($request->validated('brackets') as $row) {
                PayIrsaBracket::create($row + [
                    'effective_from' => $effectiveFrom,
                    'created_by' => $request->user()->id,
                ]);
            }
        });

        AuditLog::record('pay_irsa_brackets.updated', newValues: ['effective_from' => $effectiveFrom, 'brackets' => $request->validated('brackets')]);

        $saved = PayIrsaBracket::where('effective_from', $effectiveFrom)->orderBy('min_amount')->get();

        return response()->json(['data' => $saved], 201);
    }
}
