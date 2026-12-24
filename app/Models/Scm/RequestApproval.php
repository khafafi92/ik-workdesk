<?php

namespace App\Models\Scm;

use App\Models\User;

class RequestApproval extends Record
{
    protected $table = 'scm_request_approvals';

    public function allowsDecision(string $decision): bool
    {
        return match ($decision) {
            'sign' => true,
            'skip' => $this->role === 'crosschecked' && ! $this->is_required,
            'return', 'reject' => in_array($this->decision_mode, [$decision, 'both'], true),
            default => false,
        };
    }

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'acted_at' => 'datetime'];
    }

    public function request()
    {
        return $this->belongsTo(Procurement::class, 'request_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function signature()
    {
        return $this->belongsTo(UserSignature::class, 'signature_id');
    }
}
