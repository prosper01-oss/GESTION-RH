<?php

namespace App\Http\Controllers\Api\Pointage;

use App\Enums\PermissionName;
use App\Enums\ScanOutcome;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Pointage\AttendanceReports;
use App\Services\Pointage\SecurityDashboard;
use App\Services\Reports\ReportExporter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tableau de bord sécurité et rapports de présence (section 6), filtrables et exportables en PDF et Excel.
 */
class AttendanceReportController extends Controller
{
    /**
     * Rapport => méthode du service.
     */
    private const REPORTS = [
        'presence' => 'daily',
        'retards' => 'lateAndAbsences',
        'heures' => 'workedHours',
        'acces' => 'accessLog',
        'badges' => 'badgeStates',
    ];

    /**
     * Durée maximale d'une période, en jours : les bilans journaliers sont recalculés à chaque demande.
     */
    private const MAX_DAYS = ['retards' => 93, 'heures' => 93, 'acces' => 366];

    public function __construct(private readonly AttendanceReports $reports, private readonly ReportExporter $exporter) {}

    public function dashboard(SecurityDashboard $dashboard): JsonResponse
    {
        Gate::authorize(PermissionName::ViewAttendanceReports->value);

        return response()->json(['data' => $dashboard->summary()]);
    }

    public function show(Request $request, string $report): JsonResponse
    {
        return response()->json(['data' => $this->build($request, $report)]);
    }

    public function export(Request $request, string $report): Response
    {
        $format = $request->validate(['format' => ['required', Rule::in(['pdf', 'xlsx'])]])['format'];
        $result = $this->build($request, $report);

        AuditLog::record('report.exported', newValues: ['report' => 'pointage.'.$report, 'format' => $format] + $request->only(['from', 'to', 'department_id', 'employee_id']));

        return $format === 'pdf'
            ? $this->exporter->pdf($result['title'], $result['headers'], $result['rows'], $result['summary'], $result['filename'])
            : $this->exporter->xlsx($result['title'], $result['headers'], $result['rows'], $result['summary'], $result['filename']);
    }

    /**
     * @return array{title: string, summary: list<string>, headers: list<string>, rows: list<list<mixed>>, filename: string}
     */
    private function build(Request $request, string $report): array
    {
        abort_unless(array_key_exists($report, self::REPORTS), 404);

        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'outcome' => ['nullable', Rule::in([...array_column(ScanOutcome::cases(), 'value'), 'refuse'])],
            'state' => ['nullable', Rule::in(['actif', 'a_renouveler', 'expire', 'perdu', 'desactive', 'sans'])],
        ]);

        $from = CarbonImmutable::parse($validated['from'] ?? today());
        $to = $report === 'presence' ? $from : CarbonImmutable::parse($validated['to'] ?? $from);
        $this->authorizeReport($request, $report, $from);

        if (isset(self::MAX_DAYS[$report]) && $from->diffInDays($to) > self::MAX_DAYS[$report]) {
            abort(422, 'La période ne peut pas dépasser '.self::MAX_DAYS[$report].' jours pour ce rapport.');
        }

        return $this->reports->{self::REPORTS[$report]}([
            'from' => $from,
            'to' => $to,
            'department_id' => isset($validated['department_id']) ? (int) $validated['department_id'] : null,
            'employee_id' => isset($validated['employee_id']) ? (int) $validated['employee_id'] : null,
            'outcome' => $validated['outcome'] ?? null,
            'state' => $validated['state'] ?? null,
        ]);
    }

    /**
     * L'agent de sécurité ne consulte que la présence du jour (section 7 : « Limité (jour) »).
     */
    private function authorizeReport(Request $request, string $report, CarbonImmutable $from): void
    {
        $user = $request->user();
        if ($user->hasPermission(PermissionName::ViewAttendanceReports)) {
            return;
        }

        abort_unless($report === 'presence' && $from->isToday() && $user->hasPermission(PermissionName::ViewDailyAttendance), 403);
    }
}
