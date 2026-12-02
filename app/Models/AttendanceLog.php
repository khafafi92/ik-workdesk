<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceLog extends Model
{
    protected $fillable = [
        'employee_id',
        'work_shift_id',
        'attendance_date',
        'clock_in_at',
        'clock_in_latitude',
        'clock_in_longitude',
        'clock_in_location_id',
        'clock_in_distance_meters',
        'clock_in_within_radius',
        'clock_in_photo_path',
        'clock_in_note',
        'clock_out_at',
        'clock_out_latitude',
        'clock_out_longitude',
        'clock_out_location_id',
        'clock_out_distance_meters',
        'clock_out_within_radius',
        'clock_out_photo_path',
        'clock_out_note',
        'expected_clock_out_at',
        'late_minutes',
        'overtime_minutes',
        'overtime_leave_earned',
        'status',
    ];

    protected $casts = [
        'attendance_date' => 'date',
        'clock_in_at' => 'datetime',
        'clock_out_at' => 'datetime',
        'expected_clock_out_at' => 'datetime',
        'clock_in_latitude' => 'float',
        'clock_in_longitude' => 'float',
        'clock_out_latitude' => 'float',
        'clock_out_longitude' => 'float',
        'clock_in_distance_meters' => 'integer',
        'clock_out_distance_meters' => 'integer',
        'clock_in_within_radius' => 'boolean',
        'clock_out_within_radius' => 'boolean',
        'late_minutes' => 'integer',
        'overtime_minutes' => 'integer',
        'overtime_leave_earned' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function workShift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class);
    }

    public function clockInLocation(): BelongsTo
    {
        return $this->belongsTo(AttendanceLocation::class, 'clock_in_location_id');
    }

    public function clockOutLocation(): BelongsTo
    {
        return $this->belongsTo(AttendanceLocation::class, 'clock_out_location_id');
    }
}
