<?php

namespace Tests\Feature\Api\Pointage;

use App\Enums\EmployeeStatus;
use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\Badge;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ScanControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private ?User $guard = null;

    public function test_a_valid_badge_records_an_entry_and_shows_the_agent(): void
    {
        $this->travelTo(today()->setTime(8, 3));
        $badge = Badge::factory()->create();

        $this->scan($badge)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message', 'Pointage enregistré')
            ->assertJsonPath('employee.matricule', $badge->employee->matricule)
            ->assertJsonPath('employee.department.name', $badge->employee->department->name)
            ->assertJsonPath('attendance.type', 'entree')
            ->assertJsonPath('attendance.mode', 'scan');

        $this->assertDatabaseHas('badge_scans', ['badge_id' => $badge->id, 'outcome' => 'accepte']);
    }

    public function test_a_second_scan_within_two_minutes_is_ignored(): void
    {
        $this->travelTo(today()->setTime(8, 0));
        $badge = Badge::factory()->create();
        $this->scan($badge);

        $this->travel(90)->seconds();

        $this->scan($badge)->assertJsonPath('ok', false)->assertJsonPath('outcome', 'deja_pointe')->assertJsonPath('message', 'Déjà pointé');
        $this->assertSame(1, Attendance::count());
    }

    public function test_standard_schedule_day_alternates_four_scans(): void
    {
        $badge = Badge::factory()->create();

        foreach ([[8, 5, 'entree'], [12, 2, 'sortie'], [14, 58, 'entree'], [17, 35, 'sortie']] as [$hour, $minute, $expected]) {
            $this->travelTo(today()->setTime($hour, $minute));
            $this->scan($badge)->assertJsonPath('attendance.type', $expected);
        }
    }

    public function test_laboratory_schedule_records_entry_at_seven_and_exit_at_fifteen(): void
    {
        $laboratoire = WorkSchedule::where('name', 'Laboratoire')->firstOrFail();
        $badge = Badge::factory()->for(Employee::factory()->state(['work_schedule_id' => $laboratoire->id]))->create();

        $this->travelTo(today()->setTime(6, 55));
        $this->scan($badge)->assertJsonPath('attendance.type', 'entree');

        $this->travelTo(today()->setTime(11, 0));
        $this->scan($badge)->assertJsonPath('attendance.type', 'sortie');
    }

    public function test_a_late_arrival_closer_to_noon_is_still_an_entry(): void
    {
        $badge = Badge::factory()->create();

        $this->travelTo(today()->setTime(10, 45));

        $this->scan($badge)->assertJsonPath('attendance.type', 'entree');
    }

    public function test_an_early_departure_in_the_morning_is_an_exit(): void
    {
        $badge = Badge::factory()->create();
        $this->travelTo(today()->setTime(8, 0));
        $this->scan($badge);

        $this->travelTo(today()->setTime(9, 30));

        $this->scan($badge)->assertJsonPath('attendance.type', 'sortie');
    }

    public function test_a_forgotten_noon_exit_makes_the_afternoon_scan_an_entry(): void
    {
        $badge = Badge::factory()->create();
        $this->travelTo(today()->setTime(8, 0));
        $this->scan($badge);

        $this->travelTo(today()->setTime(15, 2));

        $this->scan($badge)->assertJsonPath('attendance.type', 'entree');
    }

    public function test_lost_expired_and_unknown_badges_are_refused_and_logged(): void
    {
        $lost = Badge::factory()->lost()->create();
        $expired = Badge::factory()->expired()->create();

        $this->scan($lost)->assertJsonPath('ok', false)->assertJsonPath('outcome', 'badge_inactif');
        $this->scan($expired)->assertJsonPath('ok', false)->assertJsonPath('outcome', 'badge_expire');
        $this->actingAs($this->guard())->postJson('/api/v1/pointage/scans', ['code' => 'OMIT-B1:'.str_repeat('x', 40)])
            ->assertJsonPath('outcome', 'inconnu')
            ->assertJsonPath('employee', null);
        $this->actingAs($this->guard())->postJson('/api/v1/pointage/scans', ['code' => 'https://example.com'])
            ->assertJsonPath('outcome', 'inconnu');

        $this->assertSame(0, Attendance::count());
        $this->assertDatabaseHas('badge_scans', ['badge_id' => $lost->id, 'outcome' => 'badge_inactif']);
        $this->assertDatabaseHas('badge_scans', ['badge_id' => $expired->id, 'outcome' => 'badge_expire']);
        $this->assertDatabaseCount('badge_scans', 4);
    }

    public function test_an_inactive_agent_is_refused(): void
    {
        $badge = Badge::factory()->for(Employee::factory()->state(['status' => EmployeeStatus::Inactif]))->create();

        $this->scan($badge)->assertJsonPath('ok', false)->assertJsonPath('outcome', 'agent_inactif');
    }

    public function test_a_forgotten_badge_is_recorded_manually_with_a_mandatory_reason(): void
    {
        $this->travelTo(today()->setTime(8, 10));
        $employee = Employee::factory()->create();

        $this->actingAs($this->guard())->postJson('/api/v1/pointage/attendances/manual', ['employee_id' => $employee->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->actingAs($this->guard())->postJson('/api/v1/pointage/attendances/manual', ['employee_id' => $employee->id, 'reason' => 'Badge oublié, CIN vérifiée'])
            ->assertCreated()
            ->assertJsonPath('attendance.type', 'entree')
            ->assertJsonPath('attendance.mode', 'manuel')
            ->assertJsonPath('attendance.reason', 'Badge oublié, CIN vérifiée');

        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.manual', 'user_id' => $this->guard()->id]);
    }

    public function test_only_reception_roles_can_scan(): void
    {
        $badge = Badge::factory()->create();

        foreach ([RoleName::RessourcesHumaines, RoleName::Personnel, RoleName::MedecinChef] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->postJson('/api/v1/pointage/scans', ['code' => $badge->qrPayload()])
                ->assertForbidden();
        }

        $this->actingAs($this->userWithRole(RoleName::AdminSecurite))
            ->postJson('/api/v1/pointage/scans', ['code' => $badge->qrPayload()])
            ->assertJsonPath('ok', true);
    }

    public function test_today_lists_recent_attendances_for_the_reception_screen(): void
    {
        $badge = Badge::factory()->create();
        Attendance::factory()->for($badge->employee)->create(['work_date' => today()->subDay(), 'recorded_at' => now()->subDay()]);
        $this->scan($badge);

        $this->actingAs($this->guard())->getJson('/api/v1/pointage/attendances/today')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee.id', $badge->employee_id);
    }

    public function test_the_reception_can_search_agents_without_seeing_personal_data(): void
    {
        Employee::factory()->create(['nom' => 'RAKOTO', 'cin' => '101234567890']);

        $response = $this->actingAs($this->guard())->getJson('/api/v1/pointage/employees?search=rako')->assertOk()->assertJsonCount(1, 'data');

        $this->assertArrayNotHasKey('cin', $response->json('data.0'));
    }

    public function test_the_badge_qr_code_is_a_link_that_a_phone_scanner_app_can_open(): void
    {
        config(['omit.pointage.badge_url' => 'http://192.168.0.132']);
        $badge = Badge::factory()->create();

        $this->assertSame('http://192.168.0.132/badge#'.$badge->token, $badge->qrPayload());
        $this->scan($badge)->assertJsonPath('ok', true);
    }

    public function test_badges_printed_with_the_first_text_format_are_still_accepted(): void
    {
        $badge = Badge::factory()->create();

        $this->actingAs($this->guard())->postJson('/api/v1/pointage/scans', ['code' => Badge::QR_PREFIX.$badge->token])
            ->assertJsonPath('ok', true);
    }

    public function test_a_link_to_another_page_is_not_a_badge(): void
    {
        $badge = Badge::factory()->create();

        $this->actingAs($this->guard())->postJson('/api/v1/pointage/scans', ['code' => 'http://192.168.0.132/autre#'.$badge->token])
            ->assertJsonPath('outcome', 'inconnu');
    }

    private function scan(Badge $badge): TestResponse
    {
        return $this->actingAs($this->guard())->postJson('/api/v1/pointage/scans', ['code' => $badge->qrPayload()]);
    }

    private function guard(): User
    {
        return $this->guard ??= $this->userWithRole(RoleName::AgentSecurite);
    }
}
