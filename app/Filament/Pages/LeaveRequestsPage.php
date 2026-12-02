<?php

namespace App\Filament\Pages;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Attendance\LeaveWorkflowService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;

class LeaveRequestsPage extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected string $view = 'filament.pages.leave-requests';

    public ?int $leaveTypeId = null;

    public string $startDate = '';

    public string $endDate = '';

    public string $reason = '';

    public $attachment = null;

    public array $decisionNotes = [];

    public function mount(): void
    {
        $this->leaveTypeId = LeaveType::query()->where('is_active', true)->orderBy('id')->value('id');
        $this->startDate = now()->toDateString();
        $this->endDate = now()->toDateString();
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Attendance Report';
    }

    public static function getNavigationLabel(): string
    {
        return 'Pengajuan Cuti & Izin';
    }

    public function getTitle(): string
    {
        return 'Pengajuan Cuti & Izin';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && $user->isActiveForAccess()
            && $user->hasPermission('attendance.leave-requests');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function submit(): void
    {
        $employee = auth()->user()?->employee;
        if (! $employee) {
            Notification::make()->danger()->title('Akun Anda belum terhubung ke data Karyawan.')->send();

            return;
        }

        $this->validate([
            'leaveTypeId' => ['required', 'integer', 'exists:leave_types,id'],
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ]);

        $leaveType = LeaveType::query()->findOrFail($this->leaveTypeId);
        $attachmentPath = $this->attachment
            ? $this->attachment->store('leave-attachments/'.now()->format('Y-m'), 'local')
            : null;

        try {
            app(LeaveWorkflowService::class)->submit(
                $employee,
                $leaveType,
                CarbonImmutable::parse($this->startDate),
                CarbonImmutable::parse($this->endDate),
                $this->reason,
                $attachmentPath,
            );

            $this->reset(['reason', 'attachment']);
            Notification::make()->success()->title('Pengajuan cuti/izin berhasil dikirim.')->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title(collect($e->errors())->flatten()->first() ?? 'Gagal mengirim pengajuan.')
                ->send();
        }
    }

    public function approveRequest(int $requestId): void
    {
        $user = auth()->user();
        $leaveRequest = LeaveRequest::query()->findOrFail($requestId);

        try {
            app(LeaveWorkflowService::class)->approve($user, $leaveRequest, $this->decisionNotes[$requestId] ?? null);
            unset($this->decisionNotes[$requestId]);
            Notification::make()->success()->title('Pengajuan disetujui.')->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first() ?? 'Gagal menyetujui.')->send();
        }
    }

    public function rejectRequest(int $requestId): void
    {
        $user = auth()->user();
        $leaveRequest = LeaveRequest::query()->findOrFail($requestId);

        try {
            app(LeaveWorkflowService::class)->reject($user, $leaveRequest, (string) ($this->decisionNotes[$requestId] ?? ''));
            unset($this->decisionNotes[$requestId]);
            Notification::make()->success()->title('Pengajuan ditolak.')->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first() ?? 'Alasan penolakan wajib diisi.')->send();
        }
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $employee = $user?->employee;
        $workflow = app(LeaveWorkflowService::class);
        $year = now()->year;

        $leaveTypes = LeaveType::query()->where('is_active', true)->orderBy('id')->get();
        $balances = collect();

        if ($employee) {
            foreach ($leaveTypes->where('deducts_balance', true) as $type) {
                $balances->push($workflow->ensureBalance($employee, $type, $year));
            }
        }

        $myRequests = $employee
            ? LeaveRequest::query()
                ->with(['leaveType', 'supervisor'])
                ->where('employee_id', $employee->id)
                ->orderByDesc('id')
                ->limit(20)
                ->get()
            : collect();

        $isHr = $user && ($user->isSystemAdministrator() || $user->hasPermission('attendance.manage') || $user->hasPermission('master.employees.manage'));

        $pendingApprovals = LeaveRequest::query()
            ->with(['employee.department', 'leaveType'])
            ->where(function ($query) use ($employee, $isHr): void {
                if ($employee) {
                    $query->orWhere(function ($q) use ($employee): void {
                        $q->where('status', LeaveRequest::STATUS_PENDING_SUPERVISOR)
                            ->where('supervisor_employee_id', $employee->id);
                    });
                }
                if ($isHr) {
                    $query->orWhere('status', LeaveRequest::STATUS_PENDING_HR)
                        ->orWhere('status', LeaveRequest::STATUS_PENDING_SUPERVISOR);
                }
            })
            ->orderByDesc('id')
            ->get()
            ->filter(fn (LeaveRequest $req): bool => $workflow->canApproveAsSupervisor($user, $req) || $workflow->canApproveAsHr($user, $req));

        return [
            'employee' => $employee,
            'leaveTypes' => $leaveTypes,
            'balances' => $balances,
            'myRequests' => $myRequests,
            'pendingApprovals' => $pendingApprovals,
        ];
    }
}
