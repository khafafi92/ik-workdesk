<?php

namespace Database\Seeders;

use App\Models\AttendanceLocation;
use App\Models\LeaveType;
use App\Models\WorkShift;
use Illuminate\Database\Seeder;

class AttendanceSetupSeeder extends Seeder
{
    public function run(): void
    {
        WorkShift::query()->updateOrCreate(
            ['code' => 'reguler-flexi'],
            [
                'name' => 'Reguler Flexi (08:00 - 17:00)',
                'clock_in_time' => '08:00:00',
                'clock_out_time' => '17:00:00',
                'work_duration_minutes' => 540,
                'late_tolerance_minutes' => 60,
                'overtime_leave_threshold_minutes' => 300,
                'is_flexible_shift' => true,
                'work_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
                'is_default' => true,
                'is_active' => true,
            ],
        );

        $locations = [
            [
                'code' => 'flexible-location',
                'name' => 'Flexible Location',
                'address' => 'Bebas lokasi (WFA / Dinas Luar)',
                'latitude' => null,
                'longitude' => null,
                'radius_meters' => 0,
                'is_flexible' => true,
                'is_active' => true,
            ],
            [
                'code' => 'site-ltro',
                'name' => 'Site LTRO',
                'address' => '933V+4HP, Jl. Lintas Sumatera Jl. Raya Palembang - Jambi, Pinang Banjar, Kec. Sungai Lilin, Kabupaten Musi Banyuasin, Sumatera Selatan 30755, Indonesia',
                'latitude' => -2.6471661,
                'longitude' => 104.0939459,
                'radius_meters' => 150,
                'is_flexible' => false,
                'is_active' => true,
            ],
            [
                'code' => 'menara-anugrah',
                'name' => 'Menara Anugrah',
                'address' => 'Lot. 8.6, Ktr. Taman E3.3, Jl. Mega Kuningan Barat No.8.7, RT.1/RW.2, Kuningan, Kuningan Tim., Kecamatan Setiabudi, Kota Jakarta Selatan, Daerah Khusus Ibukota Jakarta 12950, Indonesia',
                'latitude' => -6.2315419,
                'longitude' => 106.8275641,
                'radius_meters' => 70,
                'is_flexible' => false,
                'is_active' => true,
            ],
            [
                'code' => 'kediaman-bapak-zulfan',
                'name' => 'Kediaman Bapak Zulfan',
                'address' => 'Jl. Jabir No.13A, RT.5/RW.7, Ragunan, Ps. Minggu, Kota Jakarta Selatan, Daerah Khusus Ibukota Jakarta 12550, Indonesia',
                'latitude' => -6.2987821,
                'longitude' => 106.8228913,
                'radius_meters' => 40,
                'is_flexible' => false,
                'is_active' => true,
            ],
            [
                'code' => 'kediaman-bapak-aditya',
                'name' => 'Kediaman Bapak Aditya',
                'address' => 'Perigi Baru, Pondok Aren, South Tangerang City, Banten 15228, Indonesia',
                'latitude' => -6.2757055,
                'longitude' => 106.6947731,
                'radius_meters' => 50,
                'is_flexible' => false,
                'is_active' => true,
            ],
            [
                'code' => 'office-project-alamanda',
                'name' => 'Office Project (Alamanda)',
                'address' => 'Alamanda Tower 25 Fl, Jl. TB Simatupang No.23-24, RT.1/RW.1, Cilandak Bar., Kec. Cilandak, Kota Jakarta Selatan, Daerah Khusus Ibukota Jakarta 12430, Indonesia',
                'latitude' => -6.2911467,
                'longitude' => 106.8046432,
                'radius_meters' => 30,
                'is_flexible' => false,
                'is_active' => true,
            ],
        ];

        foreach ($locations as $location) {
            AttendanceLocation::query()->updateOrCreate(
                ['code' => $location['code']],
                $location,
            );
        }

        $leaveTypes = [
            [
                'code' => 'annual',
                'name' => 'Cuti Tahunan',
                'deducts_balance' => true,
                'default_annual_quota' => 12,
                'requires_attachment' => false,
                'is_active' => true,
            ],
            [
                'code' => 'overtime',
                'name' => 'Overtime Leave',
                'deducts_balance' => true,
                'default_annual_quota' => 0,
                'requires_attachment' => false,
                'is_active' => true,
            ],
            [
                'code' => 'sick',
                'name' => 'Sakit',
                'deducts_balance' => false,
                'default_annual_quota' => 0,
                'requires_attachment' => true,
                'is_active' => true,
            ],
            [
                'code' => 'special',
                'name' => 'Izin Khusus',
                'deducts_balance' => false,
                'default_annual_quota' => 0,
                'requires_attachment' => false,
                'is_active' => true,
            ],
        ];

        foreach ($leaveTypes as $leaveType) {
            LeaveType::query()->updateOrCreate(
                ['code' => $leaveType['code']],
                $leaveType,
            );
        }
    }
}
