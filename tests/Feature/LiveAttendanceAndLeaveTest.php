<?php

namespace Tests\Feature;

use App\Models\AttendanceLocation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Attendance\LeaveWorkflowService;
use App\Services\Attendance\LiveAttendanceService;
use Carbon\CarbonImmutable;
use Database\Seeders\AttendanceSetupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LiveAttendanceAndLeaveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AttendanceSetupSeeder::class);
    }

    public function test_seeder_populates_locations_shift_and_leave_types(): void
    {
        $this->assertDatabaseHas('attendance_locations', ['code' => 'flexible-location', 'is_flexible' => true]);
        $this->assertDatabaseHas('attendance_locations', ['code' => 'site-ltro', 'radius_meters' => 150]);
        $this->assertDatabaseHas('attendance_locations', ['code' => 'menara-anugrah', 'radius_meters' => 70]);
        $this->assertDatabaseHas('attendance_locations', ['code' => 'kediaman-bapak-zulfan', 'radius_meters' => 40]);
        $this->assertDatabaseHas('attendance_locations', ['code' => 'kediaman-bapak-aditya', 'radius_meters' => 50]);
        $this->assertDatabaseHas('attendance_locations', ['code' => 'office-project-alamanda', 'radius_meters' => 30]);
        $this->assertDatabaseHas('work_shifts', ['code' => 'reguler-flexi', 'late_tolerance_minutes' => 60]);
        $this->assertDatabaseHas('leave_types', ['code' => 'overtime']);
    }

    public function test_flexi_clock_in_on_time_late_and_out_of_radius_rules(): void
    {
        $employee = $this->makeEmployee('menara-anugrah');
        $service = app(LiveAttendanceService::class);

        // 08:45 within radius -> on_time, expected_clock_out 17:45
        $log = $service->clockIn(
            $employee,
            -6.2315419,
            106.8275641,
            null,
            null,
            CarbonImmutable::parse('2026-12-01 08:45:00'),
        );

        $this->assertSame('on_time', $log->status);
        $this->assertTrue($log->clock_in_within_radius);
        $this->assertSame('17:45', $log->expected_clock_out_at->format('H:i'));

        // Out of radius without note -> rejected
        $emp2 = $this->makeEmployee('office-project-alamanda');
        $this->expectException(ValidationException::class);
        $service->clockIn($emp2, -6.1000000, 106.9000000, '', null, CarbonImmutable::parse('2026-12-01 09:10:00'));
    }

    public function test_out_of_radius_with_note_and_late_status_after_0900(): void
    {
        $employee = $this->makeEmployee('office-project-alamanda');
        $service = app(LiveAttendanceService::class);

        $log = $service->clockIn(
            $employee,
            -6.1000000,
            106.9000000,
            'GPS error di luar jangkauan',
            null,
            CarbonImmutable::parse('2026-12-01 09:15:00'),
        );

        $this->assertSame('late', $log->status);
        $this->assertSame(15, $log->late_minutes);
        $this->assertFalse($log->clock_in_within_radius);
        $this->assertSame('GPS error di luar jangkauan', $log->clock_in_note);
    }

    public function test_overtime_leave_earned_when_clocking_out_5_hours_after_expected_end(): void
    {
        $employee = $this->makeEmployee('flexible-location');
        $service = app(LiveAttendanceService::class);

        $service->clockIn($employee, null, null, null, null, CarbonImmutable::parse('2026-12-01 08:00:00'));
        $out = $service->clockOut($employee, null, null, null, null, CarbonImmutable::parse('2026-12-01 22:00:00'));

        $this->assertSame(300, $out->overtime_minutes);
        $this->assertSame(1, $out->overtime_leave_earned);

        $overtimeType = LeaveType::query()->where('code', 'overtime')->firstOrFail();
        $balance = EmployeeLeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('leave_type_id', $overtimeType->id)
            ->where('year', 2026)
            ->firstOrFail();

        $this->assertEquals(1.0, $balance->quota);
    }

    public function test_leave_request_follows_supervisor_then_hr_approval_and_deducts_balance(): void
    {
        $supervisor = $this->makeEmployee('flexible-location');
        $employee = $this->makeEmployee('flexible-location', $supervisor);
        $hrUser = User::factory()->create(['is_admin' => true]);

        $annualType = LeaveType::query()->where('code', 'annual')->firstOrFail();
        $workflow = app(LeaveWorkflowService::class);

        $request = $workflow->submit(
            $employee,
            $annualType,
            CarbonImmutable::parse('2026-12-07'),
            CarbonImmutable::parse('2026-12-08'),
            'Keperluan keluarga',
        );

        $this->assertSame(LeaveRequest::STATUS_PENDING_SUPERVISOR, $request->status);
        $this->assertEquals(2.0, $request->total_days);

        $request = $workflow->approve($supervisor->user, $request, 'Disetujui atasan');
        $this->assertSame(LeaveRequest::STATUS_PENDING_HR, $request->status);

        $request = $workflow->approve($hrUser, $request, 'Disetujui HR');
        $this->assertSame(LeaveRequest::STATUS_APPROVED, $request->status);

        $balance = EmployeeLeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('leave_type_id', $annualType->id)
            ->where('year', 2026)
            ->firstOrFail();

        $this->assertEquals(2.0, $balance->used);
        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'attendance_date' => '2026-12-07 00:00:00',
            'status' => 'leave',
        ]);
    }

    public function test_filament_attendance_and_leave_pages_render_for_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $dept = Department::query()->create(['code' => 'HR-QA', 'name' => 'HR QA', 'is_active' => true]);
        Employee::query()->create([
            'user_id' => $admin->id,
            'department_id' => $dept->id,
            'name' => $admin->name,
            'is_active' => true,
        ]);

        foreach ([
            '/panel/live-attendance-page',
            '/panel/leave-requests-page',
            '/panel/live-attendance-report-page',
            '/panel/attendance-locations',
            '/panel/work-shifts',
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    private function makeEmployee(string $locationCode, ?Employee $supervisor = null): Employee
    {
        $user = User::factory()->create(['is_admin' => false]);
        $employee = Employee::query()->create([
            'user_id' => $user->id,
            'name' => $user->name,
            'supervisor_employee_id' => $supervisor?->id,
            'is_active' => true,
        ]);

        $location = AttendanceLocation::query()->where('code', $locationCode)->firstOrFail();
        $employee->attendanceLocations()->attach($location->id);

        return $employee->fresh();
    }
}
