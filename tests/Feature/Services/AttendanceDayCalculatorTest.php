<?php

namespace Tests\Feature\Services;

use App\Enums\AttendanceType;
use App\Enums\DayStatus;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\LeaveType;
use App\Models\PermissionType;
use App\Models\PublicHoliday;
use App\Models\WorkSchedule;
use App\Services\Pointage\AttendanceDayCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AttendanceDayCalculatorTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Mercredi : jour ouvré ; le test se déroule le lendemain soir.
     */
    private const DAY = '2026-11-18';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-19 20:00'));
    }

    public function test_a_full_standard_day_on_time_is_present(): void
    {
        $employee = $this->agentWith(['08:02' => 'entree', '12:00' => 'sortie', '15:05' => 'entree', '17:30' => 'sortie']);

        $day = $this->day($employee);

        $this->assertSame(DayStatus::Present, $day['status']);
        $this->assertSame(0, $day['late_minutes']);
        $this->assertSame(6 * 60 + 23, $day['worked_minutes']);
        $this->assertSame(6 * 60 + 30, $day['expected_minutes']);
        $this->assertSame('08:02', $day['first_entry']);
        $this->assertSame('17:30', $day['last_exit']);
    }

    public function test_lateness_is_counted_from_the_start_time_beyond_the_tolerance(): void
    {
        $withinTolerance = $this->day($this->agentWith(['08:10' => 'entree', '12:00' => 'sortie', '15:00' => 'entree', '17:30' => 'sortie']));
        $late = $this->day($this->agentWith(['08:15' => 'entree', '12:00' => 'sortie', '15:20' => 'entree', '17:30' => 'sortie']));

        $this->assertSame(DayStatus::Present, $withinTolerance['status']);
        $this->assertSame(DayStatus::Retard, $late['status']);
        $this->assertSame(15 + 20, $late['late_minutes']);
    }

    public function test_laboratory_profile_uses_seven_to_fifteen(): void
    {
        $laboratoire = WorkSchedule::where('name', 'Laboratoire')->firstOrFail();
        $employee = $this->agentWith(['07:20' => 'entree', '15:00' => 'sortie'], ['work_schedule_id' => $laboratoire->id]);

        $day = $this->day($employee);

        $this->assertSame(DayStatus::Retard, $day['status']);
        $this->assertSame(20, $day['late_minutes']);
        $this->assertSame(8 * 60, $day['expected_minutes']);
    }

    public function test_no_attendance_on_a_working_day_is_an_absence(): void
    {
        $day = $this->day(Employee::factory()->create());

        $this->assertSame(DayStatus::Absent, $day['status']);
        $this->assertSame(['Matin', 'Après-midi'], $day['missing_periods']);
    }

    public function test_weekends_and_public_holidays_are_not_absences(): void
    {
        $employee = Employee::factory()->create();
        PublicHoliday::factory()->create(['date' => self::DAY, 'label' => 'Fête', 'is_recurring' => false]);

        $this->assertSame(DayStatus::Repos, $this->day($employee, '2026-11-21')['status']);
        $holiday = $this->day($employee);
        $this->assertSame(DayStatus::Repos, $holiday['status']);
        $this->assertSame('Jour férié', $holiday['justification']);
    }

    public function test_an_approved_leave_justifies_the_absence_but_a_pending_one_does_not(): void
    {
        $leaveType = LeaveType::factory()->create(['name' => 'Congé annuel']);
        $onLeave = Employee::factory()->create();
        $pending = Employee::factory()->create();
        $this->leave($onLeave, $leaveType, RequestStatus::Finalisee);
        $this->leave($pending, $leaveType, RequestStatus::Soumise);

        $day = $this->day($onLeave);
        $this->assertSame(DayStatus::Conge, $day['status']);
        $this->assertSame('Congé annuel', $day['justification']);
        $this->assertSame(DayStatus::Absent, $this->day($pending)['status']);
    }

    public function test_a_leave_starting_in_the_afternoon_leaves_the_morning_expected(): void
    {
        $leaveType = LeaveType::factory()->create();
        $employee = $this->agentWith(['08:00' => 'entree', '12:00' => 'sortie']);
        $this->leave($employee, $leaveType, RequestStatus::Approuvee, ['start_date' => self::DAY, 'starts_afternoon' => true]);

        $day = $this->day($employee);

        $this->assertSame(DayStatus::Present, $day['status']);
        $this->assertSame([], $day['missing_periods']);
        $this->assertSame(4 * 60, $day['expected_minutes']);
    }

    public function test_a_permission_justifies_lateness_and_the_covered_period(): void
    {
        $employee = $this->agentWith(['10:30' => 'entree', '12:00' => 'sortie', '15:00' => 'entree', '17:30' => 'sortie']);
        $this->permission($employee, self::DAY.' 08:00', self::DAY.' 10:30');

        $day = $this->day($employee);

        $this->assertSame(DayStatus::Present, $day['status']);
        $this->assertSame(0, $day['late_minutes']);
        $this->assertStringStartsWith('Permission : ', $day['justification']);
    }

    public function test_a_full_day_permission_without_attendance_is_not_an_absence(): void
    {
        $employee = Employee::factory()->create();
        $this->permission($employee, self::DAY.' 07:00', self::DAY.' 18:00');

        $this->assertSame(DayStatus::Permission, $this->day($employee)['status']);
    }

    public function test_an_entry_without_exit_on_a_past_day_is_incomplete(): void
    {
        $day = $this->day($this->agentWith(['08:00' => 'entree']));

        $this->assertSame(DayStatus::Incomplet, $day['status']);
        $this->assertTrue($day['incomplete']);
        $this->assertSame(['Après-midi'], $day['missing_periods']);
    }

    public function test_early_departure_and_overtime_are_measured_against_the_schedule(): void
    {
        $early = $this->day($this->agentWith(['08:00' => 'entree', '12:00' => 'sortie', '15:00' => 'entree', '16:30' => 'sortie']));
        $overtime = $this->day($this->agentWith(['08:00' => 'entree', '12:00' => 'sortie', '15:00' => 'entree', '18:10' => 'sortie']));
        $belowThreshold = $this->day($this->agentWith(['08:00' => 'entree', '12:00' => 'sortie', '15:00' => 'entree', '17:40' => 'sortie']));

        $this->assertSame(60, $early['early_departure_minutes']);
        $this->assertSame(40, $overtime['overtime_minutes']);
        $this->assertSame('en_attente', $overtime['overtime_status']);
        $this->assertSame(0, $belowThreshold['overtime_minutes']);
    }

    public function test_today_before_the_start_time_the_agent_is_not_yet_absent(): void
    {
        $employee = Employee::factory()->create();

        $this->travelTo(CarbonImmutable::parse('2026-11-19 08:05'));
        $this->assertSame(DayStatus::AVenir, $this->day($employee, '2026-11-19')['status']);

        $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00'));
        $this->assertSame(DayStatus::Absent, $this->day($employee, '2026-11-19')['status']);
    }

    public function test_today_an_open_entry_is_in_progress_until_the_next_period_starts(): void
    {
        $employee = Employee::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-11-19 10:00'));
        $this->attendance($employee, '2026-11-19 08:00', AttendanceType::Entree);

        $morning = $this->day($employee, '2026-11-19');
        $this->assertSame(DayStatus::Present, $morning['status']);
        $this->assertTrue($morning['in_progress']);

        $this->travelTo(CarbonImmutable::parse('2026-11-19 15:30'));
        $this->assertSame(DayStatus::Incomplet, $this->day($employee, '2026-11-19')['status']);
    }

    public function test_cancelled_attendances_are_ignored(): void
    {
        $employee = Employee::factory()->create();
        $this->attendance($employee, self::DAY.' 08:00', AttendanceType::Entree)->update(['cancelled_at' => now()]);

        $this->assertSame(DayStatus::Absent, $this->day($employee)['status']);
    }

    /**
     * @param  array<string, string>  $times
     * @param  array<string, mixed>  $attributes
     */
    private function agentWith(array $times, array $attributes = []): Employee
    {
        $employee = Employee::factory()->create($attributes);
        foreach ($times as $time => $type) {
            $this->attendance($employee, self::DAY.' '.$time, AttendanceType::from($type));
        }

        return $employee;
    }

    private function attendance(Employee $employee, string $at, AttendanceType $type): Attendance
    {
        $moment = CarbonImmutable::parse($at);

        return Attendance::factory()->for($employee)->create(['work_date' => $moment->toDateString(), 'recorded_at' => $moment, 'type' => $type]);
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function leave(Employee $employee, LeaveType $leaveType, RequestStatus $status, array $detail = []): void
    {
        EmployeeRequest::factory()
            ->for($employee)
            ->leave($leaveType, $detail + ['start_date' => '2026-11-16', 'end_date' => '2026-11-20', 'requested_days' => 5])
            ->status($status)
            ->create();
    }

    private function permission(Employee $employee, string $start, string $end): void
    {
        $request = EmployeeRequest::factory()->for($employee)->status(RequestStatus::Approuvee)->create(['request_type' => RequestType::Permission]);
        $request->permissionDetail()->create([
            'permission_type_id' => PermissionType::factory()->create()->id,
            'start_at' => $start,
            'end_at' => $end,
            'duration_hours' => CarbonImmutable::parse($start)->diffInHours(CarbonImmutable::parse($end)),
            'reason' => 'Rendez-vous',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function day(Employee $employee, string $date = self::DAY): array
    {
        $date = CarbonImmutable::parse($date);

        return app(AttendanceDayCalculator::class)->compute(collect([$employee->fresh()]), $date, $date)->first();
    }
}
