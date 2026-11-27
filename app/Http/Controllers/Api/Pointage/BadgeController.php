<?php

namespace App\Http\Controllers\Api\Pointage;

use App\Enums\BadgeStatus;
use App\Enums\EmployeeStatus;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pointage\BadgeResource;
use App\Http\Resources\Pointage\PointageEmployeeResource;
use App\Models\Badge;
use App\Models\Employee;
use App\Services\Pointage\BadgeDocument;
use App\Services\Pointage\BadgeService;
use App\Services\Pointage\QrCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Gestion des badges par l'Admin de sécurité (section 4.5).
 */
class BadgeController extends Controller
{
    public function __construct(private readonly BadgeService $badges) {}

    /**
     * Agents actifs et leur badge en cours, filtrables par état du badge.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize(PermissionName::ManageBadges->value);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer'],
            'badge' => ['nullable', Rule::in(['sans', 'actif', 'a_renouveler', 'expire'])],
        ]);

        $alertDate = today()->addDays((int) config('omit.pointage.badge_renewal_alert_days'));

        $employees = Employee::query()
            ->with(['department', 'workSchedule', 'activeBadge'])
            ->where('status', EmployeeStatus::Actif)
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->search($search))
            ->when($filters['department_id'] ?? null, fn ($query, int $departmentId) => $query->where('department_id', $departmentId))
            ->when($filters['badge'] ?? null, fn ($query, string $state) => match ($state) {
                'sans' => $query->whereDoesntHave('badges', fn (Builder $badges) => $badges->active()),
                'actif' => $query->whereHas('badges', fn (Builder $badges) => $badges->active()->where('expires_on', '>', $alertDate)),
                'a_renouveler' => $query->whereHas('badges', fn (Builder $badges) => $badges->active()->whereBetween('expires_on', [today(), $alertDate])),
                'expire' => $query->whereHas('badges', fn (Builder $badges) => $badges->active()->where('expires_on', '<', today())),
            })
            ->orderBy('nom')
            ->orderBy('prenom')
            ->paginate(20)
            ->withQueryString();

        return PointageEmployeeResource::collection($employees);
    }

    /**
     * Historique de tous les badges émis pour un agent.
     */
    public function history(Employee $employee): AnonymousResourceCollection
    {
        Gate::authorize(PermissionName::ManageBadges->value);

        return BadgeResource::collection($employee->badges()->with(['issuer', 'deactivator'])->latest('id')->get());
    }

    public function store(Employee $employee): JsonResponse
    {
        Gate::authorize(PermissionName::ManageBadges->value);

        $badge = $this->badges->issue($employee, request()->user());

        return BadgeResource::make($badge)->response()->setStatusCode(201);
    }

    public function lost(Request $request, Badge $badge): JsonResponse
    {
        Gate::authorize(PermissionName::ManageBadges->value);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'reissue' => ['sometimes', 'boolean'],
        ]);

        $replacement = $this->badges->declareLost($badge, $data['reason'], $request->user(), $data['reissue'] ?? true);

        return response()->json([
            'message' => $replacement ? 'Badge désactivé et nouveau badge émis.' : 'Badge désactivé.',
            'data' => $replacement ? BadgeResource::make($replacement) : null,
        ]);
    }

    public function deactivate(Request $request, Badge $badge): BadgeResource
    {
        Gate::authorize(PermissionName::ManageBadges->value);

        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return BadgeResource::make($this->badges->deactivate($badge, $data['reason'], $request->user()));
    }

    /**
     * Image du QR code, pour l'aperçu à l'écran.
     */
    public function qr(Badge $badge): Response
    {
        Gate::authorize(PermissionName::ManageBadges->value);

        return response(QrCode::svg($badge->qrPayload()), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * PDF prêt à imprimer : un badge précis, une sélection, ou tous les badges actifs d'un service.
     */
    public function print(Request $request, BadgeDocument $document): Response
    {
        Gate::authorize(PermissionName::ManageBadges->value);

        $data = $request->validate([
            'badge_ids' => ['required_without:department_id', 'array', 'max:200'],
            'badge_ids.*' => ['integer'],
            'department_id' => ['required_without:badge_ids', 'nullable', 'integer'],
        ]);

        $badges = Badge::query()
            ->where('status', BadgeStatus::Actif)
            ->when($data['badge_ids'] ?? null, fn ($query, array $ids) => $query->whereIn('id', $ids))
            ->when($data['department_id'] ?? null, fn ($query, int $departmentId) => $query->whereHas('employee', fn (Builder $employees) => $employees->where('department_id', $departmentId)))
            ->with('employee')
            ->get()
            ->sortBy(fn (Badge $badge): string => $badge->employee->nom.' '.$badge->employee->prenom)
            ->values();

        abort_if($badges->isEmpty(), 404, 'Aucun badge actif à imprimer.');

        return $document->pdf($badges)->stream('badges-'.now()->format('Ymd-His').'.pdf');
    }
}
