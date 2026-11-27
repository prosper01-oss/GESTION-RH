<?php

namespace Tests\Feature\Api\Pointage;

use App\Enums\AttendanceType;
use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AttendanceCorrectionControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-19 18:00'));
    }

    public function test_admin_modifies_a_pointage_and_the_original_value_is_kept(): void
    {
        $attendance = $this->attendance('2026-11-19 08:25');
        $admin = $this->userWithRole(RoleName::AdminSecurite);

        $this->actingAs($admin)->putJson("/api/v1/pointage/attendances/{$attendance->id}", [
            'recorded_at' => '2026-11-19T07:58',
            'type' => 'entree',
            'reason' => 'Lecteur en panne à 07h58, attesté par le chef de poste',
        ])->assertOk()->assertJsonPath('data.time', '07:58');

        $this->assertDatabaseHas('attendance_corrections', [
            'attendance_id' => $attendance->id,
            'action' => 'modification',
            'corrected_by' => $admin->id,
            'reason' => 'Lecteur en panne à 07h58, attesté par le chef de poste',
        ]);
        $correction = $attendance->corrections()->sole();
        $this->assertSame(['recorded_at' => '2026-11-19 08:25', 'type' => 'entree'], $correction->old_values);
        $this->assertSame(['recorded_at' => '2026-11-19 07:58', 'type' => 'entree'], $correction->new_values);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.modification', 'user_id' => $admin->id]);
    }

    public function test_reason_is_mandatory(): void
    {
        $attendance = $this->attendance('2026-11-19 08:25');

        $this->actingAs($this->userWithRole(RoleName::AdminSecurite))
            ->putJson("/api/v1/pointage/attendances/{$attendance->id}", ['recorded_at' => '2026-11-19T07:58', 'type' => 'entree'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
    }

    public function test_admin_adds_a_forgotten_exit_and_cancels_an_erroneous_scan(): void
    {
        $admin = $this->userWithRole(RoleName::AdminSecurite);
        $employee = Employee::factory()->create();
        $wrong = $this->attendance('2026-11-19 09:00', $employee);

        $this->actingAs($admin)->postJson('/api/v1/pointage/attendances', [
            'employee_id' => $employee->id,
            'recorded_at' => '2026-11-19T12:01',
            'type' => 'sortie',
            'reason' => 'Sortie de midi non scannée',
        ])->assertCreated()->assertJsonPath('data.mode', 'manuel');

        $this->actingAs($admin)->deleteJson("/api/v1/pointage/attendances/{$wrong->id}", ['reason' => 'Scan par erreur du badge d\'un collègue'])->assertOk();

        $this->assertNotNull($wrong->fresh()->cancelled_at);
        $this->assertSame(1, Attendance::valid()->where('employee_id', $employee->id)->count());
        $this->actingAs($admin)->getJson("/api/v1/pointage/employees/{$employee->id}/corrections")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.action', 'annulation')
            ->assertJsonPath('data.1.action', 'ajout');
    }

    public function test_a_pointage_cannot_be_dated_in_the_future(): void
    {
        $this->actingAs($this->userWithRole(RoleName::AdminSecurite))->postJson('/api/v1/pointage/attendances', [
            'employee_id' => Employee::factory()->create()->id,
            'recorded_at' => '2026-11-20T08:00',
            'type' => 'entree',
            'reason' => 'Anticipation',
        ])->assertUnprocessable()->assertJsonValidationErrors('recorded_at');
    }

    public function test_only_the_security_admin_corrects_pointages(): void
    {
        $attendance = $this->attendance('2026-11-19 08:25');

        foreach ([RoleName::AgentSecurite, RoleName::RessourcesHumaines, RoleName::MedecinChef] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->putJson("/api/v1/pointage/attendances/{$attendance->id}", ['recorded_at' => '2026-11-19T07:58', 'type' => 'entree', 'reason' => 'Essai'])
                ->assertForbidden();
        }
    }

    private function attendance(string $at, ?Employee $employee = null): Attendance
    {
        $moment = CarbonImmutable::parse($at);

        return Attendance::factory()->for($employee ?? Employee::factory())->create(['work_date' => $moment->toDateString(), 'recorded_at' => $moment, 'type' => AttendanceType::Entree]);
    }
}
