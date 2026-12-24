<?php

namespace App\Models\Scm;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CbeApprovalPolicy extends Record
{
    protected $table = 'scm_cbe_approval_policies';

    public function scopeForRequest(Builder $query, Procurement $request): Builder
    {
        return $query->where('company', $request->company)->where('need_type', $request->need_type);
    }

    public function acknowledger()
    {
        return $this->belongsTo(User::class, 'acknowledger_id');
    }

    public function crosschecker()
    {
        return $this->belongsTo(User::class, 'crosschecker_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
