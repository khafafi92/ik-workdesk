<?php

namespace App\Models\Scm;

use App\Models\FinancePoPayment;
use App\Models\InventoryReceipt;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Record
{
    protected $table = 'scm_purchase_orders';

    protected function casts(): array
    {
        return ['issued_at' => 'date', 'cancelled_at' => 'datetime', 'signed_at' => 'datetime', 'snapshot' => 'array'];
    }

    public function isSigned(): bool
    {
        return filled($this->signed_path) && $this->signed_at !== null;
    }

    public function canUploadSignedScan(bool $hasReceipts): bool
    {
        return $this->status !== 'cancelled'
            && (! $hasReceipts || (blank($this->signed_path) && $this->signed_at === null))
            && ! $this->payments()->exists();
    }

    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function request()
    {
        return $this->belongsTo(Procurement::class, 'request_id');
    }

    public function cbe()
    {
        return $this->belongsTo(Cbe::class);
    }

    public function payments()
    {
        return $this->hasMany(FinancePoPayment::class, 'purchase_order_id');
    }

    public function receipts()
    {
        return $this->hasMany(InventoryReceipt::class, 'purchase_order_id');
    }

    public function serviceReceipts(): HasMany
    {
        return $this->hasMany(ServiceReceipt::class);
    }
}
