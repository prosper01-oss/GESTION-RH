<?php

namespace App\Http\Controllers\Api\Paie;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Paie\SavePayItemRequest;
use App\Models\AuditLog;
use App\Models\PayItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PayItemController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePaySettings->value);

        $items = PayItem::query()
            ->when($request->boolean('all'), fn ($q) => $q, fn ($q) => $q->active())
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $items]);
    }

    public function store(SavePayItemRequest $request): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePaySettings->value);

        $item = PayItem::create($request->validated());
        AuditLog::record('pay_item.created', $item, newValues: $request->validated());

        return response()->json(['data' => $item], 201);
    }

    public function update(SavePayItemRequest $request, PayItem $payItem): JsonResponse
    {
        Gate::authorize(PermissionName::ManagePaySettings->value);

        abort_if($payItem->is_system, 422, 'Une rubrique système ne peut pas être modifiée.');

        $old = $payItem->only(array_keys($request->validated()));
        $payItem->update($request->validated());
        AuditLog::record('pay_item.updated', $payItem, $old, $request->validated());

        return response()->json(['data' => $payItem->fresh()]);
    }
}
