<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkShift extends Model
{
    protected $fillable = [
        'code',
        'name',
        'clock_in_time',
        'clock_out_time',
        'work_duration_minutes',
        'late_tolerance_minutes',
        'overtime_leave_threshold_minutes',
        'is_flexible_shift',
        'work_days',
        'is_default',
        'is_active',
    ];

    protected $casts = [
        'work_duration_minutes' => 'integer',
        'late_tolerance_minutes' => 'integer',
        'overtime_leave_threshold_minutes' => 'integer',
        'is_flexible_shift' => 'boolean',
        'work_days' => 'array',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public static function defaultShift(): ?self
    {
        return self::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
    }
}
