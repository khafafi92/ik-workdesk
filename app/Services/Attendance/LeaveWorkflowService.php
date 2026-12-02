<?php

namespace App\Services\Attendance;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveWorkflowService
{
    public function countWorkingDays(Employee $employee, CarbonImmutable $start, CarbonImmutable $end): int
    {
        if ($end->lessThan($start)) {
            return 0;
        }

        $shift = app(LiveAttendanceService::class)->resolveShiftFor($employee);
        $workDays = $shift->work_days ?: ['mon', 'tue', 'wed', 'thu', 'fri'];
        $dayMap = [1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun'];

        $count = 0;
        foreach (CarbonPeriod::create($start, $end) as $date) {
            if (in_array($dayMap[$date->dayOfWeekIso] ?? '', $workDays, true)) {
                $count++;
            }
        }

        return $count;
    }

    public function ensureBalance(Employee $employee, LeaveType $leaveType, int $year): EmployeeLeaveBalance
    {
        return EmployeeLeaveBalance::query()->firstOrCreate(
            [
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'year' => $year,
            ],
            [
                'quota' => (float) $leaveType->default_annual_quota,
                'used' => 0,
            ],
        );
    }

    public function submit(
        Employee $employee,
        LeaveType $leaveType,
        CarbonImmutable $startDate,
        CarbonImmutable $endDate,
        string $reason,
        ?string $attachmentPath = null,
    ): LeaveRequest {
        $totalDays = $this->countWorkingDays($employee, $startDate, $endDate);

        if ($totalDays <= 0) {
            throw ValidationException::withMessages([
                'end_date' => __('Selected date range contains no working days.'),
            ]);
        }

        if ($leaveType->requires_attachment && blank($attachmentPath)) {
            throw ValidationException::withMessages([
                'attachment' => __('Attachment is required for this leave type.'),
            ]);
        }

        if ($leaveType->deducts_balance) {
            $balance = $this->ensureBalance($employee, $leaveType, $startDate->year);

            if ($balance->remaining() < $totalDays) {
                throw ValidationException::withMessages([
                    'leave_type_id' => __('Insufficient leave balance. Remaining: :days day(s).', ['days' => $balance->remaining()]),
                ]);
            }
        }

        $supervisorId = $employee->supervisor_employee_id;
        $initialStatus = $supervisorId !== null
            ? LeaveRequest::STATUS_PENDING_SUPERVISOR
            : LeaveRequest::STATUS_PENDING_HR;

        return LeaveRequest::query()->create([
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'supervisor_employee_id' => $supervisorId,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_days' => $totalDays,
            'reason' => trim($reason),
            'attachment_path' => $attachmentPath,
            'status' => $initialStatus,
        ]);
    }

    public function canApproveAsSupervisor(User $user, LeaveRequest $request): bool
    {
        if ($request->status !== LeaveRequest::STATUS_PENDING_SUPERVISOR) {
            return false;
        }

        return $user->isSystemAdministrator()
            || ($user->employee !== null && (int) $user->employee->id === (int) $request->supervisor_employee_id);
    }

    public function canApproveAsHr(User $user, LeaveRequest $request): bool
    {
        if ($request->status !== LeaveRequest::STATUS_PENDING_HR) {
            return false;
        }

        return $user->isSystemAdministrator()
            || $user->hasPermission('attendance.manage')
            || $user->hasPermission('master.employees.manage');
    }

    public function approve(User $actor, LeaveRequest $request, ?string $note = null): LeaveRequest
    {
        return DB::transaction(function () use ($actor, $request, $note): LeaveRequest {
            $locked = LeaveRequest::query()->with(['employee', 'leaveType'])->lockForUpdate()->findOrFail($request->id);

            if ($this->canApproveAsSupervisor($actor, $locked)) {
                $locked->update([
                    'status' => LeaveRequest::STATUS_PENDING_HR,
                    'supervisor_decided_by' => $actor->id,
                    'supervisor_decided_at' => now(),
                    'supervisor_note' => filled($note) ? trim($note) : null,
                ]);

                return $locked->fresh();
            }

            if ($this->canApproveAsHr($actor, $locked)) {
                if ($locked->leaveType->deducts_balance) {
                    $balance = EmployeeLeaveBalance::query()
                        ->where('employee_id', $locked->employee_id)
                        ->where('leave_type_id', $locked->leave_type_id)
                        ->where('year', CarbonImmutable::parse($locked->start_date)->year)
                        ->lockForUpdate()
                        ->first();

                    if (! $balance) {
                        $balance = $this->ensureBalance($locked->employee, $locked->leaveType, CarbonImmutable::parse($locked->start_date)->year);
                    }

                    if ($balance->remaining() < (float) $locked->total_days) {
                        throw ValidationException::withMessages([
                            'balance' => __('Insufficient leave balance to approve this request.'),
                        ]);
                    }

                    $balance->increment('used', (float) $locked->total_days);
                }

                $locked->update([
                    'status' => LeaveRequest::STATUS_APPROVED,
                    'hr_decided_by' => $actor->id,
                    'hr_decided_at' => now(),
                    'hr_note' => filled($note) ? trim($note) : null,
                ]);

                $this->markLeaveDates($locked);

                return $locked->fresh();
            }

            abort(403, __('You are not authorized to approve this leave request.'));
        });
    }

    public function reject(User $actor, LeaveRequest $request, string $note): LeaveRequest
    {
        $trimmed = trim($note);
        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'note' => __('Rejection reason is required.'),
            ]);
        }

        return DB::transaction(function () use ($actor, $request, $trimmed): LeaveRequest {
            $locked = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($this->canApproveAsSupervisor($actor, $locked)) {
                $locked->update([
                    'status' => LeaveRequest::STATUS_REJECTED,
                    'supervisor_decided_by' => $actor->id,
                    'supervisor_decided_at' => now(),
                    'supervisor_note' => $trimmed,
                ]);

                return $locked->fresh();
            }

            if ($this->canApproveAsHr($actor, $locked)) {
                $locked->update([
                    'status' => LeaveRequest::STATUS_REJECTED,
                    'hr_decided_by' => $actor->id,
                    'hr_decided_at' => now(),
                    'hr_note' => $trimmed,
                ]);

                return $locked->fresh();
            }

            abort(403, __('You are not authorized to reject this leave request.'));
        });
    }

    private function markLeaveDates(LeaveRequest $request): void
    {
        $shift = app(LiveAttendanceService::class)->resolveShiftFor($request->employee);
        $workDays = $shift->work_days ?: ['mon', 'tue', 'wed', 'thu', 'fri'];
        $dayMap = [1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun'];

        $period = CarbonPeriod::create(
            CarbonImmutable::parse($request->start_date),
            CarbonImmutable::parse($request->end_date),
        );

        foreach ($period as $date) {
            if (! in_array($dayMap[$date->dayOfWeekIso] ?? '', $workDays, true)) {
                continue;
            }

            AttendanceLog::query()->firstOrCreate(
                [
                    'employee_id' => $request->employee_id,
                    'attendance_date' => $date->toDateString(),
                ],
                [
                    'work_shift_id' => $shift->exists ? $shift->id : null,
                    'status' => 'leave',
                    'clock_in_note' => $request->leaveType?->name.': '.$request->reason,
                ],
            );
        }
    }
}
