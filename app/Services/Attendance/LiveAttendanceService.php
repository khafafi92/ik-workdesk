<?php

namespace App\Services\Attendance;

use App\Models\AttendanceLocation;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveType;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LiveAttendanceService
{
    /**
     * Calculate distance in meters between two GPS coordinates using the Haversine formula.
     */
    public function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round($earthRadius * 2 * asin(min(1.0, sqrt($a))));
    }

    /**
     * Resolve active locations assigned to the employee, falling back to Flexible Location if none assigned.
     *
     * @return Collection<int, AttendanceLocation>
     */
    public function assignedLocationsFor(Employee $employee): Collection
    {
        $locations = $employee->attendanceLocations()
            ->where('is_active', true)
            ->get();

        if ($locations->isNotEmpty()) {
            return $locations;
        }

        return AttendanceLocation::query()
            ->where('is_active', true)
            ->where('is_flexible', true)
            ->get();
    }

    /**
     * Evaluate employee GPS coordinates against assigned locations.
     *
     * @return array{location: ?AttendanceLocation, distance_meters: ?int, within_radius: bool}
     */
    public function evaluateLocation(Employee $employee, ?float $latitude, ?float $longitude): array
    {
        $locations = $this->assignedLocationsFor($employee);

        $flexible = $locations->firstWhere('is_flexible', true);
        if ($flexible !== null) {
            return [
                'location' => $flexible,
                'distance_meters' => 0,
                'within_radius' => true,
            ];
        }

        if ($latitude === null || $longitude === null) {
            return [
                'location' => $locations->first(),
                'distance_meters' => null,
                'within_radius' => false,
            ];
        }

        $bestLocation = null;
        $bestDistance = null;

        foreach ($locations as $location) {
            if ($location->latitude === null || $location->longitude === null) {
                continue;
            }

            $distance = $this->distanceMeters($latitude, $longitude, $location->latitude, $location->longitude);

            if ($bestDistance === null || $distance < $bestDistance) {
                $bestDistance = $distance;
                $bestLocation = $location;
            }
        }

        if ($bestLocation === null) {
            return [
                'location' => null,
                'distance_meters' => null,
                'within_radius' => false,
            ];
        }

        return [
            'location' => $bestLocation,
            'distance_meters' => $bestDistance,
            'within_radius' => $bestDistance <= (int) $bestLocation->radius_meters,
        ];
    }

    public function resolveShiftFor(Employee $employee): WorkShift
    {
        $shift = $employee->workShift;

        if ($shift && $shift->is_active) {
            return $shift;
        }

        return WorkShift::defaultShift() ?? new WorkShift([
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '17:00:00',
            'work_duration_minutes' => 540,
            'late_tolerance_minutes' => 60,
            'overtime_leave_threshold_minutes' => 300,
            'is_flexible_shift' => true,
            'work_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
        ]);
    }

    public function clockIn(
        Employee $employee,
        ?float $latitude,
        ?float $longitude,
        ?string $note = null,
        ?string $photoPath = null,
        ?CarbonImmutable $now = null,
    ): AttendanceLog {
        $now ??= CarbonImmutable::now();
        $shift = $this->resolveShiftFor($employee);
        $geo = $this->evaluateLocation($employee, $latitude, $longitude);
        $trimmedNote = trim((string) $note);

        if (! $geo['within_radius'] && mb_strlen($trimmedNote) < 3) {
            throw ValidationException::withMessages([
                'note' => __('You are outside the allowed attendance radius. Please fill in a reason note (e.g., out of range or GPS error).'),
            ]);
        }

        return DB::transaction(function () use ($employee, $shift, $geo, $latitude, $longitude, $trimmedNote, $photoPath, $now): AttendanceLog {
            $dateString = $now->toDateString();

            $existing = AttendanceLog::query()
                ->where('employee_id', $employee->id)
                ->whereDate('attendance_date', $dateString)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->clock_in_at !== null) {
                throw ValidationException::withMessages([
                    'clock_in' => __('You have already clocked in today.'),
                ]);
            }

            $scheduledStart = CarbonImmutable::parse($dateString.' '.$shift->clock_in_time, $now->getTimezone());
            $graceDeadline = $scheduledStart->addMinutes((int) $shift->late_tolerance_minutes);

            $effectiveStart = $now->lessThan($scheduledStart) ? $scheduledStart : $now;
            $expectedClockOut = $shift->is_flexible_shift
                ? $effectiveStart->addMinutes((int) $shift->work_duration_minutes)
                : CarbonImmutable::parse($dateString.' '.$shift->clock_out_time, $now->getTimezone());

            $isLate = $now->greaterThan($graceDeadline);
            $lateMinutes = $isLate ? (int) $graceDeadline->diffInMinutes($now) : 0;

            return AttendanceLog::query()->updateOrCreate(
                [
                    'employee_id' => $employee->id,
                    'attendance_date' => $dateString,
                ],
                [
                    'work_shift_id' => $shift->exists ? $shift->id : null,
                    'clock_in_at' => $now,
                    'clock_in_latitude' => $latitude,
                    'clock_in_longitude' => $longitude,
                    'clock_in_location_id' => $geo['location']?->id,
                    'clock_in_distance_meters' => $geo['distance_meters'],
                    'clock_in_within_radius' => $geo['within_radius'],
                    'clock_in_photo_path' => $photoPath,
                    'clock_in_note' => $trimmedNote !== '' ? $trimmedNote : null,
                    'expected_clock_out_at' => $expectedClockOut,
                    'late_minutes' => $lateMinutes,
                    'status' => $isLate ? 'late' : 'on_time',
                ],
            );
        });
    }

    public function clockOut(
        Employee $employee,
        ?float $latitude,
        ?float $longitude,
        ?string $note = null,
        ?string $photoPath = null,
        ?CarbonImmutable $now = null,
    ): AttendanceLog {
        $now ??= CarbonImmutable::now();
        $shift = $this->resolveShiftFor($employee);
        $geo = $this->evaluateLocation($employee, $latitude, $longitude);
        $trimmedNote = trim((string) $note);

        if (! $geo['within_radius'] && mb_strlen($trimmedNote) < 3) {
            throw ValidationException::withMessages([
                'note' => __('You are outside the allowed attendance radius. Please fill in a reason note (e.g., out of range or GPS error).'),
            ]);
        }

        return DB::transaction(function () use ($employee, $shift, $geo, $latitude, $longitude, $trimmedNote, $photoPath, $now): AttendanceLog {
            $log = AttendanceLog::query()
                ->where('employee_id', $employee->id)
                ->whereNotNull('clock_in_at')
                ->whereNull('clock_out_at')
                ->orderByDesc('attendance_date')
                ->lockForUpdate()
                ->first();

            if (! $log) {
                throw ValidationException::withMessages([
                    'clock_out' => __('No active clock-in record found to clock out.'),
                ]);
            }

            $expectedClockOut = $log->expected_clock_out_at
                ? CarbonImmutable::instance($log->expected_clock_out_at)
                : CarbonImmutable::instance($log->clock_in_at)->addMinutes((int) $shift->work_duration_minutes);

            $overtimeMinutes = $now->greaterThan($expectedClockOut)
                ? (int) $expectedClockOut->diffInMinutes($now)
                : 0;

            $threshold = (int) $shift->overtime_leave_threshold_minutes;
            $earnedOvertimeLeave = ($threshold > 0 && $overtimeMinutes >= $threshold && (int) $log->overtime_leave_earned === 0) ? 1 : 0;

            $log->update([
                'clock_out_at' => $now,
                'clock_out_latitude' => $latitude,
                'clock_out_longitude' => $longitude,
                'clock_out_location_id' => $geo['location']?->id,
                'clock_out_distance_meters' => $geo['distance_meters'],
                'clock_out_within_radius' => $geo['within_radius'],
                'clock_out_photo_path' => $photoPath,
                'clock_out_note' => $trimmedNote !== '' ? $trimmedNote : null,
                'overtime_minutes' => $overtimeMinutes,
                'overtime_leave_earned' => (int) $log->overtime_leave_earned + $earnedOvertimeLeave,
            ]);

            if ($earnedOvertimeLeave > 0) {
                $this->creditOvertimeLeave($employee, (int) CarbonImmutable::parse($log->attendance_date)->year, $earnedOvertimeLeave);
            }

            return $log->fresh();
        });
    }

    private function creditOvertimeLeave(Employee $employee, int $year, int $days): void
    {
        $overtimeType = LeaveType::query()->firstOrCreate(
            ['code' => 'overtime'],
            [
                'name' => 'Overtime Leave',
                'deducts_balance' => true,
                'default_annual_quota' => 0,
                'requires_attachment' => false,
                'is_active' => true,
            ],
        );

        $balance = EmployeeLeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('leave_type_id', $overtimeType->id)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if (! $balance) {
            EmployeeLeaveBalance::query()->create([
                'employee_id' => $employee->id,
                'leave_type_id' => $overtimeType->id,
                'year' => $year,
                'quota' => $days,
                'used' => 0,
            ]);

            return;
        }

        $balance->increment('quota', $days);
    }
}
