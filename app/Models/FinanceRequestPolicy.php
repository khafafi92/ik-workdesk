<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinanceRequestPolicy extends Model
{
    protected $guarded = ['id'];

    public function reviewersForSteps(): array
    {
        if ($this->kind === 'payment' && $this->company === 'KPMOG') {
            return match (count($this->reviewers)) {
                1 => ['', $this->reviewers[0]],
                3 => [$this->reviewers[0], $this->reviewers[2]],
                default => $this->reviewers,
            };
        }

        return $this->reviewers;
    }

    protected function casts(): array
    {
        return ['reviewers' => 'array', 'version' => 'integer'];
    }
}
