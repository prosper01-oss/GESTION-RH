<?php

namespace Tests\Feature\Api\Pointage;

use App\Enums\EmployeeStatus;
use App\Enums\RoleName;
use App\Models\Badge;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class BadgeControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private ?User $admin = null;

    public function test_admin_issues_a_badge_valid_for_two_years_without_exposing_the_token(): void
    {
        $employee = Employee::factory()->create();

        $response = $this->actingAs($this->admin())->postJson("/api/v1/pointage/employees/{$employee->id}/badges")
            ->assertCreated()
            ->assertJsonPath('data.status', 'actif')
            ->assertJsonPath('data.expires_on', today()->addYears(2)->toDateString());

        $this->assertArrayNotHasKey('token', $response->json('data'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'badge.issued']);
    }

    public function test_reissuing_replaces_the_previous_badge_and_keeps_history(): void
    {
        $old = Badge::factory()->create();

        $this->actingAs($this->admin())->postJson("/api/v1/pointage/employees/{$old->employee_id}/badges")->assertCreated();

        $this->assertSame('remplace', $old->fresh()->status->value);
        $this->actingAs($this->admin())->getJson("/api/v1/pointage/employees/{$old->employee_id}/badges")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.status', 'actif')
            ->assertJsonPath('data.1.status', 'remplace');
    }

    public function test_a_lost_badge_is_refused_at_the_scanner_and_its_replacement_is_accepted(): void
    {
        $lost = Badge::factory()->create();

        $this->actingAs($this->admin())->postJson("/api/v1/pointage/badges/{$lost->id}/lost", ['reason' => 'Perdu au marché'])
            ->assertOk()
            ->assertJsonPath('data.status', 'actif');

        $replacement = Badge::where('employee_id', $lost->employee_id)->where('status', 'actif')->sole();
        $this->assertNotSame($lost->token, $replacement->token);

        $guard = $this->userWithRole(RoleName::AgentSecurite);
        $this->actingAs($guard)->postJson('/api/v1/pointage/scans', ['code' => $lost->qrPayload()])->assertJsonPath('outcome', 'badge_inactif');
        $this->actingAs($guard)->postJson('/api/v1/pointage/scans', ['code' => $replacement->qrPayload()])->assertJsonPath('ok', true);
        $this->assertDatabaseHas('audit_logs', ['action' => 'badge.perdu']);
    }

    public function test_a_badge_cannot_be_issued_for_an_inactive_agent(): void
    {
        $employee = Employee::factory()->create(['status' => EmployeeStatus::Inactif]);

        $this->actingAs($this->admin())->postJson("/api/v1/pointage/employees/{$employee->id}/badges")->assertConflict();
    }

    public function test_index_filters_agents_by_badge_state(): void
    {
        $withoutBadge = Employee::factory()->create();
        $expiringSoon = Badge::factory()->create(['expires_on' => today()->addDays(10)]);
        Badge::factory()->create();

        $this->actingAs($this->admin())->getJson('/api/v1/pointage/badges?badge=sans')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $withoutBadge->id);
        $this->actingAs($this->admin())->getJson('/api/v1/pointage/badges?badge=a_renouveler')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.active_badge.expires_soon', true)
            ->assertJsonPath('data.0.id', $expiringSoon->employee_id);
    }

    public function test_qr_preview_and_print_by_department(): void
    {
        $department = Department::factory()->create(['color' => '#16a34a']);
        $badge = Badge::factory()->for(Employee::factory()->for($department))->create();

        $this->actingAs($this->admin())->get("/api/v1/pointage/badges/{$badge->id}/qr")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');

        $response = $this->actingAs($this->admin())->get("/api/v1/pointage/badges/print?department_id={$department->id}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_security_guard_and_rh_cannot_manage_badges(): void
    {
        $employee = Employee::factory()->create();

        foreach ([RoleName::AgentSecurite, RoleName::RessourcesHumaines] as $role) {
            $this->actingAs($this->userWithRole($role))->postJson("/api/v1/pointage/employees/{$employee->id}/badges")->assertForbidden();
        }
    }

    private function admin(): User
    {
        return $this->admin ??= $this->userWithRole(RoleName::AdminSecurite);
    }
}
