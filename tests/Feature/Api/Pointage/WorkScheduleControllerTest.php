<?php

namespace Tests\Feature\Api\Pointage;

use App\Enums\RoleName;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class WorkScheduleControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_standard_and_laboratory_profiles_are_provided(): void
    {
        $this->actingAs($this->admin())->getJson('/api/v1/pointage/work-schedules')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Standard')
            ->assertJsonPath('data.0.is_default', true)
            ->assertJsonPath('data.0.morning_start', '08:00')
            ->assertJsonPath('data.0.afternoon_end', '17:30')
            ->assertJsonPath('data.1.name', 'Laboratoire')
            ->assertJsonPath('data.1.morning_start', '07:00')
            ->assertJsonPath('data.1.morning_end', '15:00')
            ->assertJsonPath('data.1.afternoon_start', null);
    }

    public function test_admin_changes_hours_and_tolerance_without_a_developer(): void
    {
        $standard = WorkSchedule::where('name', 'Standard')->firstOrFail();

        $this->actingAs($this->admin())->putJson("/api/v1/pointage/work-schedules/{$standard->id}", [
            'name' => 'Standard',
            'morning_start' => '07:30',
            'morning_end' => '12:00',
            'afternoon_start' => '14:30',
            'afternoon_end' => '17:30',
            'late_tolerance_minutes' => 15,
        ])->assertOk()->assertJsonPath('data.morning_start', '07:30')->assertJsonPath('data.late_tolerance_minutes', 15);

        $this->assertDatabaseHas('audit_logs', ['action' => 'work_schedule.updated']);
    }

    public function test_afternoon_must_follow_the_morning(): void
    {
        $this->actingAs($this->admin())->postJson('/api/v1/pointage/work-schedules', [
            'name' => 'Nuit',
            'morning_start' => '08:00',
            'morning_end' => '12:00',
            'afternoon_start' => '11:00',
            'afternoon_end' => '17:00',
            'late_tolerance_minutes' => 10,
        ])->assertUnprocessable()->assertJsonValidationErrors('afternoon_start');
    }

    public function test_a_new_default_profile_replaces_the_previous_one(): void
    {
        $this->actingAs($this->admin())->postJson('/api/v1/pointage/work-schedules', [
            'name' => 'Garde',
            'morning_start' => '06:00',
            'morning_end' => '18:00',
            'late_tolerance_minutes' => 5,
            'is_default' => true,
        ])->assertCreated();

        $this->assertSame(['Garde'], WorkSchedule::where('is_default', true)->pluck('name')->all());
    }

    public function test_profile_is_assigned_to_a_whole_department(): void
    {
        $laboratoire = WorkSchedule::where('name', 'Laboratoire')->firstOrFail();
        $department = Department::factory()->create();
        Employee::factory()->count(3)->for($department)->create();
        $other = Employee::factory()->create();

        $this->actingAs($this->admin())->postJson("/api/v1/pointage/work-schedules/{$laboratoire->id}/assign", ['department_id' => $department->id])
            ->assertOk()
            ->assertJsonPath('count', 3);

        $this->assertSame(3, $laboratoire->employees()->count());
        $this->assertNull($other->fresh()->work_schedule_id);
    }

    public function test_only_the_security_admin_manages_schedules(): void
    {
        $this->actingAs($this->userWithRole(RoleName::AgentSecurite))->getJson('/api/v1/pointage/work-schedules')->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::RessourcesHumaines))->getJson('/api/v1/pointage/work-schedules')->assertForbidden();
    }

    private function admin(): User
    {
        return $this->userWithRole(RoleName::AdminSecurite);
    }
}
