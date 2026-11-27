<?php

namespace Tests\Feature\Api\Pointage;

use App\Enums\EmployeeStatus;
use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class KioskControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_wall_screen_shows_a_qr_code_pointing_to_the_check_in_page(): void
    {
        config(['omit.pointage.kiosk_url' => 'http://192.168.0.132']);

        $response = $this->actingAs($this->userWithRole(RoleName::AgentSecurite))
            ->getJson('/api/v1/pointage/kiosk/code')
            ->assertOk()
            ->assertJsonPath('rotation', 30);

        $this->assertMatchesRegularExpression('#^http://192\\.168\\.0\\.132/pointer\?c=[0-9a-f]{32}$#', $response->json('url'));
        $this->assertStringStartsWith('<svg', $response->json('svg'));
    }

    public function test_only_the_reception_can_display_the_wall_qr_code(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Personnel))->getJson('/api/v1/pointage/kiosk/code')->assertForbidden();
    }

    public function test_an_agent_checks_in_by_scanning_the_wall_qr_code_with_their_phone(): void
    {
        $this->travelTo(today()->setTime(8, 2));
        $agent = $this->agentWithFiche();
        $claim = $this->claim($this->wallCode())->assertJsonPath('ok', true)->json('claim');

        $this->actingAs($agent)->postJson('/api/v1/pointage/kiosk/check-in', ['claim' => $claim])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('employee.id', $agent->employee_id)
            ->assertJsonPath('attendance.type', 'entree')
            ->assertJsonPath('attendance.mode', 'borne');

        $this->assertDatabaseHas('badge_scans', ['employee_id' => $agent->employee_id, 'outcome' => 'accepte', 'scanned_by' => $agent->id]);
    }

    public function test_the_wall_code_still_works_just_after_it_changes_but_not_later(): void
    {
        $this->travelTo(today()->setTime(8, 0, 10));
        $code = $this->wallCode();

        $this->travel(30)->seconds();
        $this->claim($code)->assertJsonPath('ok', true);

        $this->travel(30)->seconds();
        $this->claim($code)->assertJsonPath('ok', false)->assertJsonPath('outcome', 'qr_perime');
    }

    public function test_an_agent_has_a_few_minutes_to_log_in_after_scanning(): void
    {
        $this->travelTo(today()->setTime(8, 0));
        $agent = $this->agentWithFiche();
        $claim = $this->claim($this->wallCode())->json('claim');

        $this->travel(4)->minutes();
        $this->checkIn($agent, $claim)->assertJsonPath('ok', true);

        $this->travelTo(today()->setTime(12, 0));
        $this->checkIn($agent, $claim)->assertJsonPath('ok', false)->assertJsonPath('outcome', 'qr_perime');
        $this->assertSame(1, Attendance::count());
    }

    public function test_a_forged_ticket_is_refused(): void
    {
        $this->checkIn($this->agentWithFiche(), 'faux-ticket')->assertJsonPath('ok', false)->assertJsonPath('outcome', 'qr_perime');
        $this->assertSame(0, Attendance::count());
    }

    public function test_a_second_check_in_within_two_minutes_is_ignored(): void
    {
        $this->travelTo(today()->setTime(8, 0));
        $agent = $this->agentWithFiche();
        $this->checkIn($agent, $this->claim($this->wallCode())->json('claim'));

        $this->travel(1)->minutes();

        $this->checkIn($agent, $this->claim($this->wallCode())->json('claim'))->assertJsonPath('outcome', 'deja_pointe');
        $this->assertSame(1, Attendance::count());
    }

    public function test_an_account_without_an_agent_record_or_an_inactive_agent_cannot_check_in(): void
    {
        $claim = $this->claim($this->wallCode())->json('claim');

        $this->checkIn($this->userWithRole(RoleName::AgentSecurite), $claim)->assertJsonPath('outcome', 'sans_fiche');

        $inactive = $this->agentWithFiche(EmployeeStatus::Inactif);
        $this->checkIn($inactive, $claim)->assertJsonPath('outcome', 'agent_inactif');
        $this->assertSame(0, Attendance::count());
    }

    public function test_checking_in_requires_being_logged_in(): void
    {
        $this->postJson('/api/v1/pointage/kiosk/check-in', ['claim' => 'x'])->assertUnauthorized();
    }

    private function wallCode(): string
    {
        $url = $this->actingAs($this->userWithRole(RoleName::AgentSecurite))->getJson('/api/v1/pointage/kiosk/code')->json('url');
        $this->app['auth']->forgetGuards();

        return substr($url, strrpos($url, '=') + 1);
    }

    private function claim(string $code): TestResponse
    {
        return $this->getJson('/api/v1/pointage/kiosk/claim?code='.$code)->assertOk();
    }

    private function checkIn(User $user, string $claim): TestResponse
    {
        return $this->actingAs($user)->postJson('/api/v1/pointage/kiosk/check-in', ['claim' => $claim])->assertOk();
    }

    private function agentWithFiche(EmployeeStatus $status = EmployeeStatus::Actif): User
    {
        $user = $this->userWithRole(RoleName::Personnel);
        $user->update(['employee_id' => Employee::factory()->create(['status' => $status])->id]);

        return $user;
    }
}
