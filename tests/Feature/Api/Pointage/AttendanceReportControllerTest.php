<?php

namespace Tests\Feature\Api\Pointage;

use App\Enums\AttendanceType;
use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\Badge;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\RefusedBadgeAlert;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AttendanceReportControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-19 10:00'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function reports(): array
    {
        return ['presence' => ['presence'], 'retards' => ['retards'], 'heures' => ['heures'], 'acces' => ['acces'], 'badges' => ['badges']];
    }

    #[DataProvider('reports')]
    public function test_each_report_is_viewable_and_exportable_in_pdf_and_excel(string $report): void
    {
        Badge::factory()->create();

        $this->actingAs($this->admin())->getJson("/api/v1/pointage/reports/{$report}?from=2026-11-16&to=2026-11-19")
            ->assertOk()
            ->assertJsonStructure(['data' => ['title', 'summary', 'headers', 'rows']]);

        $this->actingAs($this->admin())->get("/api/v1/pointage/reports/{$report}/export?from=2026-11-16&to=2026-11-19&format=pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->admin())->get("/api/v1/pointage/reports/{$report}/export?from=2026-11-16&to=2026-11-19&format=xlsx")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertDatabaseHas('audit_logs', ['action' => 'report.exported']);
    }

    public function test_late_and_absence_report_cumulates_per_agent_with_detail(): void
    {
        $employee = Employee::factory()->create(['nom' => 'Rakoto']);
        $this->pointage($employee, '2026-11-18 08:30', AttendanceType::Entree);
        $this->pointage($employee, '2026-11-18 12:00', AttendanceType::Sortie);
        $this->pointage($employee, '2026-11-18 15:00', AttendanceType::Entree);
        $this->pointage($employee, '2026-11-18 17:30', AttendanceType::Sortie);

        $rows = $this->actingAs($this->userWithRole(RoleName::RessourcesHumaines))
            ->getJson("/api/v1/pointage/reports/retards?from=2026-11-17&to=2026-11-18&employee_id={$employee->id}")
            ->assertOk()
            ->json('data.rows');

        $this->assertCount(1, $rows);
        $this->assertSame([1, '30 min', 1], [$rows[0][3], $rows[0][4], $rows[0][5]]);
        $this->assertSame('17/11 absent ; 18/11 retard 30 min', $rows[0][8]);
    }

    public function test_worked_hours_are_compared_with_expected_hours(): void
    {
        $employee = Employee::factory()->create();
        $this->pointage($employee, '2026-11-18 08:00', AttendanceType::Entree);
        $this->pointage($employee, '2026-11-18 12:00', AttendanceType::Sortie);

        $rows = $this->actingAs($this->admin())
            ->getJson("/api/v1/pointage/reports/heures?from=2026-11-18&to=2026-11-18&employee_id={$employee->id}")
            ->json('data.rows');

        $this->assertSame([1, '6 h 30', '4 h 00', '−2 h 30'], [$rows[0][3], $rows[0][4], $rows[0][5], $rows[0][6]]);
    }

    public function test_access_log_and_badge_report_show_refused_and_lost_badges(): void
    {
        $lost = Badge::factory()->lost()->create();
        Employee::factory()->create(['nom' => 'Sansbadge']);
        $this->actingAs($this->userWithRole(RoleName::AgentSecurite))->postJson('/api/v1/pointage/scans', ['code' => $lost->qrPayload()]);

        $access = $this->actingAs($this->admin())->getJson('/api/v1/pointage/reports/acces?from=2026-11-19&to=2026-11-19&outcome=refuse')->json('data');
        $this->assertCount(1, $access['rows']);
        $this->assertSame('Badge désactivé', $access['rows'][0][5]);

        $badges = $this->actingAs($this->admin())->getJson('/api/v1/pointage/reports/badges')->json('data.rows');
        $states = array_column($badges, 3);
        $this->assertContains('Perdu ou volé', $states);
        $this->assertContains('Aucun badge actif', $states);
    }

    public function test_security_guard_only_sees_todays_presence_report(): void
    {
        $guard = $this->userWithRole(RoleName::AgentSecurite);

        $this->actingAs($guard)->getJson('/api/v1/pointage/reports/presence')->assertOk();
        $this->actingAs($guard)->getJson('/api/v1/pointage/reports/presence?from=2026-11-18')->assertForbidden();
        $this->actingAs($guard)->getJson('/api/v1/pointage/reports/retards?from=2026-11-01&to=2026-11-19')->assertForbidden();
        $this->actingAs($guard)->getJson('/api/v1/pointage/dashboard')->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::Personnel))->getJson('/api/v1/pointage/reports/presence')->assertForbidden();
    }

    public function test_long_periods_and_unknown_reports_are_rejected(): void
    {
        $this->actingAs($this->admin())->getJson('/api/v1/pointage/reports/heures?from=2026-01-01&to=2026-11-19')->assertUnprocessable();
        $this->actingAs($this->admin())->getJson('/api/v1/pointage/reports/inconnu')->assertNotFound();
    }

    public function test_dashboard_shows_live_presence_and_alerts(): void
    {
        $onSite = Employee::factory()->create(['nom' => 'Present']);
        $left = Employee::factory()->create();
        Employee::factory()->create();
        $this->pointage($onSite, '2026-11-19 07:55', AttendanceType::Entree);
        $this->pointage($left, '2026-11-19 08:00', AttendanceType::Entree);
        $this->pointage($left, '2026-11-19 09:30', AttendanceType::Sortie);
        $this->pointage($left, '2026-11-18 08:00', AttendanceType::Entree);
        Badge::factory()->expired()->for($onSite)->create();
        Badge::factory()->for($left)->create(['expires_on' => today()->addDays(5)]);

        $data = $this->actingAs($this->admin())->getJson('/api/v1/pointage/dashboard')->assertOk()->json('data');

        $this->assertSame(['total' => 3, 'present' => 2, 'retard' => 0, 'absent' => 1, 'justifie' => 0, 'a_venir' => 0], $data['counts']);
        $this->assertSame([$onSite->id], array_column($data['on_site'], 'employee_id'));
        $this->assertSame([$onSite->id], array_column($data['alerts']['expired_badges'], 'employee_id'));
        $this->assertSame(1, $data['alerts']['expiring_badges']);
        $this->assertSame([['employee_id' => $left->id, 'name' => mb_strtoupper($left->nom).' '.$left->prenom, 'date' => '2026-11-18']], $data['alerts']['incomplete']);
    }

    public function test_a_lost_badge_presented_alerts_the_security_admin_once(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $guard = $this->userWithRole(RoleName::AgentSecurite);
        $lost = Badge::factory()->lost()->create();

        $this->actingAs($guard)->postJson('/api/v1/pointage/scans', ['code' => $lost->qrPayload()]);
        $this->actingAs($guard)->postJson('/api/v1/pointage/scans', ['code' => $lost->qrPayload()]);

        Notification::assertSentToTimes($admin, RefusedBadgeAlert::class, 1);
        Notification::assertNotSentTo($guard, RefusedBadgeAlert::class);
    }

    private function pointage(Employee $employee, string $at, AttendanceType $type): void
    {
        $moment = CarbonImmutable::parse($at);
        Attendance::factory()->for($employee)->create(['work_date' => $moment->toDateString(), 'recorded_at' => $moment, 'type' => $type]);
    }

    private function admin(): User
    {
        return $this->admin ??= $this->userWithRole(RoleName::AdminSecurite);
    }
}
