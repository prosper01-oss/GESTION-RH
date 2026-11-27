<?php

namespace App\Http\Controllers\Api\Paie;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Paie\SavePayConfigRequest;
use App\Models\AuditLog;
use App\Models\PayConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PayConfigController extends Controller
{
    /**
     * Toutes les versions de tous les paramètres, groupées par clé.
     */
    public function index(): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePaySettings->value);

        $configs = PayConfig::query()
            ->with('createdBy:id,name')
            ->orderBy('key')
            ->orderByDesc('effective_from')
            ->get()
            ->groupBy('key');

        return response()->json(['data' => $configs]);
    }

    public function store(SavePayConfigRequest $request): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePaySettings->value);

        $config = PayConfig::create($request->validated() + ['created_by' => $request->user()->id]);
        AuditLog::record('pay_config.created', $config, newValues: $request->validated());

        return response()->json(['data' => $config->load('createdBy:id,name')], 201);
    }
}
