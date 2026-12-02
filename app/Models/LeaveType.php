<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends Model
{
    protected $fillable = [
        'code',
        'name',
        'deducts_balance',
        'default_annual_quota',
        'requires_attachment',
        'is_active',
    ];

    protected $casts = [
        'deducts_balance' => 'boolean',
        'default_annual_quota' => 'float',
        'requires_attachment' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function balances(): HasMany
    {
        return $this->hasMany(EmployeeLeaveBalance::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }
}
