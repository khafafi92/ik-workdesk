<?php

namespace App\Models\Scm;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptRoute extends Record
{
    protected $table = 'scm_receipt_routes';

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'version' => 'integer'];
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }
}
