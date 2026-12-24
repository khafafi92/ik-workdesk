<?php

namespace App\Models;

use App\Models\Scm\PurchaseOrder;
use App\Models\Scm\ServiceReceipt;
use Illuminate\Database\Eloquent\Model;

class FinancePoPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'paid_on' => 'date', 'cancelled_at' => 'datetime', 'amount_minor' => 'integer',
            'required_progress_bps' => 'integer', 'vendor_bank_snapshot' => 'array', 'invoice_check' => 'array'];
    }

    public function serviceProgressRequirement(): ?int
    {
        return match ($this->kind) {
            'dp' => null,
            'settlement' => 10000,
            default => $this->required_progress_bps ?? 10000,
        };
    }

    public function serviceReceipt()
    {
        return $this->belongsTo(ServiceReceipt::class);
    }

    public function order()
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function files()
    {
        return $this->hasMany(FinancePoPaymentFile::class, 'payment_id');
    }
}
