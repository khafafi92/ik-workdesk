<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class FinanceErSubmission extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'submitted_at' => 'datetime'];
    }

    public function files(): BelongsToMany
    {
        return $this->belongsToMany(FinanceRequestFile::class, 'finance_er_submission_files', 'submission_id', 'file_id');
    }
}
