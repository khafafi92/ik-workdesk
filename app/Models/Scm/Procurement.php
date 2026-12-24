<?php

namespace App\Models\Scm;

use App\Models\AtkRequest;
use App\Models\Department;
use App\Models\FinanceBudgetLine;
use App\Models\FinanceRequest;
use App\Models\User;
use App\Models\WorkProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Procurement extends Record
{
    protected $table = 'scm_requests';

    public function displayStatus(): string
    {
        return $this->approval_outcome ?? $this->status;
    }

    public static function statusCounts(Builder $query): Collection
    {
        return (clone $query)->selectRaw('COALESCE(approval_outcome, status) as display_status, count(*) as total')
            ->groupByRaw('COALESCE(approval_outcome, status)')->pluck('total', 'display_status');
    }

    protected function casts(): array
    {
        return ['date' => 'date', 'needed_at' => 'date', 'submitted_at' => 'datetime', 'received_at' => 'datetime', 'completed_at' => 'datetime', 'prepared_signed_at' => 'datetime', 'requires_cbo3' => 'boolean', 'budget_estimate_minor' => 'integer', 'source_atk_quantities' => 'array'];
    }

    public function sourceAtkRequest()
    {
        return $this->belongsTo(AtkRequest::class, 'source_atk_request_id');
    }

    public function preparedSignature()
    {
        return $this->belongsTo(UserSignature::class, 'prepared_signature_id');
    }

    public function hasPreparedSignature(): bool
    {
        return $this->prepared_signed_at !== null && $this->preparedSignature !== null
            && ($this->kind !== 'SR' || $this->status !== 'draft' || (int) $this->preparedSignature->user_id === (int) $this->requester_id);
    }

    public function approvals()
    {
        return $this->hasMany(RequestApproval::class, 'request_id')->orderBy('round')->orderBy('position');
    }

    public function items()
    {
        return $this->hasMany(RequestItem::class, 'request_id')->orderBy('position');
    }

    public function candidates()
    {
        return $this->hasMany(Candidate::class, 'request_id');
    }

    public function cbe()
    {
        return $this->hasOne(Cbe::class, 'request_id');
    }

    public function canReceiveGoods(): bool
    {
        return $this->kind === 'PR'
            && in_array($this->status, ['selected', 'legal', 'completed'], true)
            && $this->cbe?->status === 'final'
            && $this->cbe->selected_vendor_id
            && $this->purchaseOrder
            && $this->purchaseOrder->status !== 'cancelled'
            && (int) $this->purchaseOrder->cbe_id === (int) $this->cbe->id;
    }

    public function purchaseOrder()
    {
        return $this->hasOne(PurchaseOrder::class, 'request_id');
    }

    public function legalCase()
    {
        return $this->hasOne(LegalCase::class, 'request_id');
    }

    public function financeRequests(): HasMany
    {
        return $this->hasMany(FinanceRequest::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function numberReservation()
    {
        return $this->hasOne(RequestNumber::class, 'request_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function project()
    {
        return $this->belongsTo(WorkProject::class, 'work_project_id');
    }

    public function projectNumbering()
    {
        return $this->belongsTo(ProjectNumbering::class, 'project_numbering_id');
    }

    public function financeBudgetLine()
    {
        return $this->belongsTo(FinanceBudgetLine::class, 'finance_budget_line_id');
    }

    public function cbeProjectName(): string
    {
        $name = $this->projectNumbering?->name;
        if ($name === null && preg_match('~^\d+/(.+)/(?:PR|SR)/[IVX]+/\d{4}$~', $this->number, $parts)) {
            $name = ProjectNumbering::where('code', $parts[1])->value('name');
        }

        return $name ?? $this->project?->name ?? $this->location ?? '';
    }

    public function attachments()
    {
        return $this->hasMany(Attachment::class, 'request_id');
    }

    public function audits()
    {
        return $this->hasMany(Audit::class, 'request_id')->orderByDesc('id');
    }
}
