<?php

namespace App\Models\Scm;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceReceipt extends Record
{
    protected $table = 'scm_service_receipts';

    protected function casts(): array
    {
        return ['received_on' => 'date', 'progress_bps' => 'integer'];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ServiceReceiptLine::class)->orderBy('position');
    }

    public function correction(): HasOne
    {
        return $this->hasOne(self::class, 'corrects_id');
    }
}
