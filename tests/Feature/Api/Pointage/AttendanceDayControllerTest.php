<?php

namespace Tests\Feature\Api\Pointage;

use App\Enums\AttendanceType;
use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AttendanceDayControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-19 10:00'));
    }

    public function test_daily_list_counts_present_late_and_absent_agents(): void
    {
        $department = Department::factory()->create();
        $onTime = Employee::factory()->for($department)->create();
        $late = Employee::factory()->for($department)->create();
        Employee::factory()->for($department)->create();
        $this->entry($onTime, '08:00');
        $this->entry($late, '08:40');

        $this->actingAs($this->userWithRole(RoleName::RessourcesHumaines))
            ->getJson("/api/v1/pointage/days?department_id={$department->id}")
            ->assertOk()
            ->assertJsonPath('counts.total', 3)
            ->assertJsonPath('counts.present', 2)
            ->assertJsonPath('counts.retard', 1)
            ->assertJsonPath('counts.absent', 1);

        $this->actingAs($this->userWithRole(RoleName::RessourcesHumaines))
            ->getJson("/api/v1/pointage/days?department_id={$department->id}&status=retard")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee.id', $late->id)
            ->assertJsonPath('data.0.late_minutes', 40);
    }

    public function test_security_guard_only_sees_today(): void
    {
        $guard = $this->userWithRole(RoleName::AgentSecurite);

        $this->actingAs($guard)->getJson('/api/v1/pointage/days')->assertOk();
        $this->actingAs($guard)->getJson('/api/v1/pointage/days?date=2026-11-18')->assertForbidden();
        $this->actingAs($guard)->getJson('/api/v1/pointage/employees/'.Employee::factory()->create()->id.'/days?from=2026-11-01&to=2026-11-19')->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::Personnel))->getJson('/api/v1/pointage/days')->assertForbidden();
    }

    public function test_employee_history_returns_daily_details_and_totals(): void
    {
        $employee = Employee::factory()->create();
        $this->entry($employee, '08:30', '2026-11-18');

        $this->actingAs($this->userWithRole(RoleName::AdminSecurite))
            ->getJson("/api/v1/pointage/employees/{$employee->id}/days?from=2026-11-16&to=2026-11-18")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.2.status', 'incomplet')
            ->assertJsonPath('data.2.attendances.0.time', '08:30')
            ->assertJsonPath('totals.absent_days', 2)
            ->assertJsonPath('totals.late_minutes', 30);
    }

    private function entry(Employee $employee, string $time, string $date = '2026-11-19'): void
    {
        Attendance::factory()->for($employee)->create([
            'work_date' => $date,
            'recorded_at' => CarbonImmutable::parse("{$date} {$time}"),
            'type' => AttendanceType::Entree,
        ]);
    }
}
