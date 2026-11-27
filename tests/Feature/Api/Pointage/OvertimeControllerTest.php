<?php

namespace Tests\Feature\Api\Pointage;

use App\Enums\AttendanceType;
use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OvertimeControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-19 10:00'));
    }

    public function test_the_department_manager_validates_overtime(): void
    {
        [$manager, $agent] = $this->managedAgentWithOvertime();

        $this->actingAs($manager)->getJson('/api/v1/pointage/overtime?from=2026-11-16&to=2026-11-19')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.overtime_minutes', 60)
            ->assertJsonPath('data.0.overtime_status', 'en_attente');

        $this->actingAs($manager)->postJson('/api/v1/pointage/overtime', [
            'employee_id' => $agent->id,
            'work_date' => '2026-11-18',
            'status' => 'validee',
            'comment' => 'Garde prolongée',
        ])->assertOk();

        $this->assertDatabaseHas('overtime_decisions', ['employee_id' => $agent->id, 'minutes' => 60, 'status' => 'validee', 'decided_by' => $manager->id]);
        $this->actingAs($manager)->getJson('/api/v1/pointage/overtime?from=2026-11-18&to=2026-11-18')
            ->assertJsonPath('data.0.overtime_status', 'validee');
    }

    public function test_someone_outside_the_hierarchy_cannot_decide(): void
    {
        [, $agent] = $this->managedAgentWithOvertime();

        foreach ([$this->userWithRole(RoleName::MedecinChef), $this->userWithRole(RoleName::AdminSecurite), User::factory()->forEmployee()->create()] as $user) {
            $this->actingAs($user)->postJson('/api/v1/pointage/overtime', ['employee_id' => $agent->id, 'work_date' => '2026-11-18', 'status' => 'validee'])
                ->assertForbidden();
        }
    }

    public function test_medecin_chef_decides_when_the_department_has_no_manager(): void
    {
        $agent = Employee::factory()->create();
        $this->overtimeDay($agent);

        $this->actingAs($this->userWithRole(RoleName::MedecinChef))
            ->postJson('/api/v1/pointage/overtime', ['employee_id' => $agent->id, 'work_date' => '2026-11-18', 'status' => 'refusee'])
            ->assertOk();

        $this->assertDatabaseHas('overtime_decisions', ['employee_id' => $agent->id, 'status' => 'refusee']);
    }

    public function test_a_day_without_overtime_cannot_be_validated(): void
    {
        [$manager, $agent] = $this->managedAgentWithOvertime();

        $this->actingAs($manager)->postJson('/api/v1/pointage/overtime', ['employee_id' => $agent->id, 'work_date' => '2026-11-17', 'status' => 'validee'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('work_date');
    }

    /**
     * @return array{0: User, 1: Employee}
     */
    private function managedAgentWithOvertime(): array
    {
        $manager = User::factory()->forEmployee()->create();
        $department = Department::factory()->create(['manager_employee_id' => $manager->employee_id]);
        $agent = Employee::factory()->for($department)->create();
        $this->overtimeDay($agent);

        return [$manager, $agent];
    }

    private function overtimeDay(Employee $agent): void
    {
        foreach (['08:00' => 'entree', '12:00' => 'sortie', '15:00' => 'entree', '18:30' => 'sortie'] as $time => $type) {
            Attendance::factory()->for($agent)->create([
                'work_date' => '2026-11-18',
                'recorded_at' => CarbonImmutable::parse("2026-11-18 {$time}"),
                'type' => AttendanceType::from($type),
            ]);
        }
    }
}
