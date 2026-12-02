<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $permissions = [
            'attendance.live-attendance' => 'Absen Masuk / Pulang',
            'attendance.leave-requests' => 'Pengajuan Cuti & Izin',
            'attendance.live-report' => 'Laporan Absensi HP',
            'attendance.locations' => 'Lokasi Absen',
            'attendance.shifts' => 'Shift & Jam Kerja',
        ];

        foreach ($permissions as $code => $name) {
            DB::table('permissions')->updateOrInsert(['code' => $code], [
                'name' => $name,
                'module' => 'Attendance',
                'description' => "Access {$code}.",
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('code', [
            'attendance.live-attendance',
            'attendance.leave-requests',
            'attendance.live-report',
            'attendance.locations',
            'attendance.shifts',
        ])->delete();
    }
};
