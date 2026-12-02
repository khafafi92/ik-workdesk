<?php

namespace App\Filament\Pages;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Services\Attendance\LiveAttendanceService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;

class LiveAttendancePage extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected string $view = 'filament.pages.live-attendance';

    public ?float $latitude = null;

    public ?float $longitude = null;

    public string $note = '';

    public $photo = null;

    public string $capturedPhotoData = '';

    public string $gpsError = '';

    public static function getNavigationGroup(): ?string
    {
        return 'Attendance Report';
    }

    public static function getNavigationLabel(): string
    {
        return 'Absen Masuk / Pulang';
    }

    public function getTitle(): string
    {
        return 'Absensi Kehadiran';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null
            && $user->isActiveForAccess()
            && $user->hasPermission('attendance.live-attendance');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function setCoordinates(float $latitude, float $longitude): void
    {
        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->gpsError = '';
    }

    public function setGpsError(string $message): void
    {
        $this->gpsError = $message;
    }

    public function clockIn(): void
    {
        $employee = $this->currentEmployee();
        if (! $employee) {
            Notification::make()->danger()->title('Akun Anda belum terhubung ke data Karyawan.')->send();

            return;
        }

        $photoPath = $this->storePhotoIfPresent();

        try {
            $log = app(LiveAttendanceService::class)->clockIn(
                $employee,
                $this->latitude,
                $this->longitude,
                $this->note,
                $photoPath,
            );

            $this->reset(['note', 'photo', 'capturedPhotoData']);
            $this->dispatch('attendance-recorded', hasClockedOut: false);
            Notification::make()
                ->success()
                ->title('Clock-In berhasil dicatat pukul '.$log->clock_in_at->format('H:i'))
                ->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title(collect($e->errors())->flatten()->first() ?? 'Gagal Clock-In')
                ->send();
        }
    }

    public function clockOut(): void
    {
        $employee = $this->currentEmployee();
        if (! $employee) {
            Notification::make()->danger()->title('Akun Anda belum terhubung ke data Karyawan.')->send();

            return;
        }

        $photoPath = $this->storePhotoIfPresent();

        try {
            $log = app(LiveAttendanceService::class)->clockOut(
                $employee,
                $this->latitude,
                $this->longitude,
                $this->note,
                $photoPath,
            );

            $this->reset(['note', 'photo', 'capturedPhotoData']);
            $this->dispatch('attendance-recorded', hasClockedOut: true);

            $msg = 'Clock-Out berhasil dicatat pukul '.$log->clock_out_at->format('H:i');
            if ((int) $log->overtime_leave_earned > 0) {
                $msg .= ' (+1 saldo Overtime Leave!)';
            }

            Notification::make()->success()->title($msg)->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title(collect($e->errors())->flatten()->first() ?? 'Gagal Clock-Out')
                ->send();
        }
    }

    public function resetTodayForTesting(): void
    {
        abort_unless(app()->environment('local') && auth()->user()?->isSystemAdministrator(), 403);

        $employee = $this->currentEmployee();
        if (! $employee) {
            return;
        }

        AttendanceLog::query()
            ->where('employee_id', $employee->id)
            ->whereDate('attendance_date', now()->toDateString())
            ->delete();

        $this->reset(['note', 'photo', 'capturedPhotoData']);
        $this->dispatch('attendance-recorded', hasClockedOut: false);

        Notification::make()
            ->success()
            ->title('Data absensi hari ini di-reset untuk testing.')
            ->send();
    }

    protected function getViewData(): array
    {
        $employee = $this->currentEmployee();
        $service = app(LiveAttendanceService::class);

        if (! $employee) {
            return [
                'employee' => null,
                'shift' => null,
                'locations' => collect(),
                'geo' => ['location' => null, 'distance_meters' => null, 'within_radius' => false],
                'todayLog' => null,
                'recentLogs' => collect(),
            ];
        }

        $todayLog = AttendanceLog::query()
            ->with(['clockInLocation', 'clockOutLocation'])
            ->where('employee_id', $employee->id)
            ->whereDate('attendance_date', now()->toDateString())
            ->first();

        $recentLogs = AttendanceLog::query()
            ->with(['clockInLocation', 'clockOutLocation'])
            ->where('employee_id', $employee->id)
            ->orderByDesc('attendance_date')
            ->limit(7)
            ->get();

        return [
            'employee' => $employee,
            'shift' => $service->resolveShiftFor($employee),
            'locations' => $service->assignedLocationsFor($employee),
            'geo' => $service->evaluateLocation($employee, $this->latitude, $this->longitude),
            'todayLog' => $todayLog,
            'recentLogs' => $recentLogs,
        ];
    }

    private function currentEmployee(): ?Employee
    {
        return auth()->user()?->employee;
    }

    private function storePhotoIfPresent(): ?string
    {
        if (filled($this->capturedPhotoData) && str_starts_with($this->capturedPhotoData, 'data:image/')) {
            $parts = explode(',', $this->capturedPhotoData, 2);
            $binary = isset($parts[1]) ? base64_decode($parts[1], true) : false;

            if ($binary !== false && strlen($binary) <= 5 * 1024 * 1024) {
                $path = 'attendance-photos/'.now()->format('Y-m').'/'.Str::uuid().'.jpg';
                Storage::disk('local')->put($path, $binary);

                return $path;
            }
        }

        if (! $this->photo) {
            return null;
        }

        $this->validate([
            'photo' => ['image', 'max:5120'],
        ]);

        return $this->photo->store('attendance-photos/'.now()->format('Y-m'), 'local');
    }
}
