<?php

namespace App\Filament\Pages;

use App\Models\AttendanceLog;
use App\Models\Department;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LiveAttendanceReportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected string $view = 'filament.pages.live-attendance-report';

    public string $startDate = '';

    public string $endDate = '';

    public ?int $departmentId = null;

    public string $statusFilter = 'all';

    public function mount(): void
    {
        $this->startDate = now()->startOfMonth()->toDateString();
        $this->endDate = now()->toDateString();
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Attendance Report';
    }

    public static function getNavigationLabel(): string
    {
        return 'Laporan Absensi HP';
    }

    public function getTitle(): string
    {
        return 'Laporan Kehadiran Live';
    }

    public static function getNavigationSort(): ?int
    {
        return 3;
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && $user->isActiveForAccess()
            && $user->hasPermission('attendance.live-report');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = $this->baseQuery()->with(['employee.department', 'clockInLocation', 'clockOutLocation'])->get();
        $filename = 'laporan-absensi-'.$this->startDate.'-sd-'.$this->endDate.'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Tanggal', 'Karyawan', 'Departemen', 'Jam Masuk', 'Jam Pulang', 'Status', 'Telat (Menit)', 'Lembur (Menit)', 'Overtime Leave', 'Lokasi Masuk', 'Dalam Radius', 'Catatan']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->attendance_date?->format('Y-m-d'),
                    $row->employee?->name,
                    $row->employee?->department?->name ?? '-',
                    $row->clock_in_at?->format('H:i:s') ?? '-',
                    $row->clock_out_at?->format('H:i:s') ?? '-',
                    $row->status,
                    $row->late_minutes,
                    $row->overtime_minutes,
                    $row->overtime_leave_earned,
                    $row->clockInLocation?->name ?? '-',
                    $row->clock_in_within_radius ? 'Ya' : 'Di Luar Radius',
                    $row->clock_in_note ?? '',
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function getViewData(): array
    {
        $logs = $this->baseQuery()
            ->with(['employee.department', 'clockInLocation', 'clockOutLocation'])
            ->orderByDesc('attendance_date')
            ->orderByDesc('clock_in_at')
            ->limit(200)
            ->get();

        $summary = [
            'total' => $logs->count(),
            'on_time' => $logs->where('status', 'on_time')->count(),
            'late' => $logs->where('status', 'late')->count(),
            'out_of_radius' => $logs->where('clock_in_within_radius', false)->count(),
            'overtime_leave' => $logs->sum('overtime_leave_earned'),
        ];

        return [
            'logs' => $logs,
            'summary' => $summary,
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(),
        ];
    }

    private function baseQuery(): Builder
    {
        return AttendanceLog::query()
            ->when($this->startDate !== '', fn (Builder $q) => $q->whereDate('attendance_date', '>=', $this->startDate))
            ->when($this->endDate !== '', fn (Builder $q) => $q->whereDate('attendance_date', '<=', $this->endDate))
            ->when($this->departmentId, fn (Builder $q) => $q->whereHas('employee', fn (Builder $emp) => $emp->where('department_id', $this->departmentId)))
            ->when($this->statusFilter === 'on_time', fn (Builder $q) => $q->where('status', 'on_time'))
            ->when($this->statusFilter === 'late', fn (Builder $q) => $q->where('status', 'late'))
            ->when($this->statusFilter === 'leave', fn (Builder $q) => $q->where('status', 'leave'))
            ->when($this->statusFilter === 'out_of_radius', fn (Builder $q) => $q->where('clock_in_within_radius', false));
    }
}
