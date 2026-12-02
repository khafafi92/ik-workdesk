<?php

namespace App\Services\Finance;

use App\Models\FinanceAccount;
use App\Models\FinanceBudget;
use App\Models\FinanceBudgetLine;
use App\Models\FinanceBudgetScope;
use App\Models\Scm\ProjectNumbering;
use App\Models\User;
use App\Services\Scm\Access;
use App\Services\Scm\Decimal;
use App\Services\Scm\Workflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BudgetMasters
{
    private function allowed(User $actor): void
    {
        abort_unless(Access::has($actor, 'finance.budget.manage'), 403);
    }

    public function createBudget(User $actor, array $input): FinanceBudget
    {
        $this->allowed($actor);
        $input['currency'] ??= 'IDR';
        $data = Validator::make($input, ['company' => ['required', Rule::in(array_keys(config('scm.companies')))],
            'currency' => ['required', Rule::in(config('scm.currencies'))],
            'year' => ['required', 'integer', 'between:2000,2100', Rule::unique('finance_budgets')->where('company', $input['company'] ?? '')->where('currency', $input['currency'] ?? '')],
            'amount' => 'required'])->validate();
        $amount = Decimal::parse($data['amount']);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Main budget must be more than zero.']);
        }

        return DB::transaction(function () use ($actor, $data, $amount): FinanceBudget {
            $budget = FinanceBudget::create(['company' => $data['company'], 'year' => $data['year'], 'currency' => $data['currency'], 'amount_minor' => $amount,
                'version' => 1, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
            app(Workflow::class)->audit($actor, $budget, 'buat_anggaran', ['after' => $budget->getAttributes()]);

            return $budget;
        });
    }

    public function createScope(User $actor, int $budgetId, array $input): FinanceBudgetScope
    {
        $this->allowed($actor);
        $data = Validator::make($input, [
            'need_type' => ['required', Rule::in(['HO', 'PROJECT'])],
            'project_numbering_id' => 'nullable|integer|exists:scm_project_numbering,id',
            'is_multi_year' => 'sometimes|boolean',
            'end_year' => 'nullable|integer|between:2000,2100',
            'amount' => 'required',
        ])->validate();
        $projectId = ($data['project_numbering_id'] ?? null) ?: null;
        if (($data['need_type'] === 'HO' && $projectId) || ($data['need_type'] === 'PROJECT' && (! $projectId || ! ProjectNumbering::whereKey($projectId)->where('is_active', true)->exists()))) {
            throw ValidationException::withMessages(['project_numbering_id' => 'Select active project for Project budget; empty it for HO.']);
        }
        $isMultiYear = $data['need_type'] === 'PROJECT' && (bool) ($data['is_multi_year'] ?? false);
        $endYear = $isMultiYear && filled($data['end_year'] ?? null) ? (int) $data['end_year'] : null;
        if (! $isMultiYear && filled($data['end_year'] ?? null)) {
            throw ValidationException::withMessages(['end_year' => 'End year applies only to multi-year project budgets.']);
        }
        $amount = Decimal::parse($data['amount']);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Allocation must be more than zero.']);
        }

        return DB::transaction(function () use ($actor, $budgetId, $data, $projectId, $isMultiYear, $endYear, $amount): FinanceBudgetScope {
            $budget = FinanceBudget::lockForUpdate()->findOrFail($budgetId);
            if ($endYear !== null && $endYear < $budget->year) {
                throw ValidationException::withMessages(['end_year' => 'End year must be greater than or equal to the budget year.']);
            }
            $key = $projectId ? 'PROJECT:'.$projectId : 'HO';
            if ($budget->scopes()->where('scope_key', $key)->exists()) {
                throw ValidationException::withMessages(['need_type' => 'This HO allocation or project already exists.']);
            }
            if ($budget->scopes()->sum('amount_minor') + $amount > $budget->amount_minor) {
                throw ValidationException::withMessages(['amount' => 'Head office and project allocations exceed the main budget.']);
            }
            $extra = Schema::hasColumn('finance_budget_scopes', 'is_multi_year')
                ? ['is_multi_year' => $isMultiYear, 'end_year' => $endYear]
                : [];
            $scope = $budget->scopes()->create([
                'need_type' => $data['need_type'],
                'project_numbering_id' => $projectId,
                'scope_key' => $key,
                'amount_minor' => $amount,
                'version' => 1,
                ...$extra,
            ]);
            app(Workflow::class)->audit($actor, $scope, 'alokasi_anggaran_ho_project', ['budget_id' => $budget->id, 'after' => $scope->getAttributes()]);

            return $scope;
        }, 3);
    }

    public function createLine(User $actor, int $scopeId, array $input): void
    {
        $this->allowed($actor);
        $data = Validator::make($input, ['department_id' => 'required|integer|exists:departments,id', 'account_id' => 'required|integer|exists:finance_accounts,id', 'amount' => 'required'])->validate();
        $amount = Decimal::parse($data['amount']);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Allocation must be more than zero.']);
        }
        DB::transaction(function () use ($actor, $scopeId, $data, $amount): void {
            $scope = FinanceBudgetScope::lockForUpdate()->with('budget')->findOrFail($scopeId);
            if (! FinanceAccount::whereKey($data['account_id'])->where('company', $scope->budget->company)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['account_id' => 'Select active COA for this budget company.']);
            }
            if ($scope->lines()->where('department_id', $data['department_id'])->where('account_id', $data['account_id'])->exists()) {
                throw ValidationException::withMessages(['account_id' => 'This department and COA allocation already exists.']);
            }
            if ($scope->lines()->sum('amount_minor') + $amount > $scope->amount_minor) {
                throw ValidationException::withMessages(['amount' => 'Total department allocation exceeds the HO budget or project.']);
            }
            $line = $scope->lines()->create(['department_id' => $data['department_id'], 'account_id' => $data['account_id'], 'amount_minor' => $amount, 'version' => 1]);
            app(Workflow::class)->audit($actor, $line, 'alokasi_anggaran_departemen', ['scope_id' => $scope->id, 'after' => $line->getAttributes()]);
        }, 3);
    }

    public function updateAmount(User $actor, string $level, int $id, int $version, string $value): void
    {
        $this->allowed($actor);
        $amount = Decimal::parse($value);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Budget must be more than zero.']);
        }
        DB::transaction(function () use ($actor, $level, $id, $version, $amount): void {
            if ($level === 'budget') {
                $record = FinanceBudget::lockForUpdate()->findOrFail($id);
                $allocated = $record->scopes()->sum('amount_minor');
            } elseif ($level === 'scope') {
                $budgetId = FinanceBudgetScope::findOrFail($id)->budget_id;
                $budget = FinanceBudget::lockForUpdate()->findOrFail($budgetId);
                $record = $budget->scopes()->lockForUpdate()->findOrFail($id);
                $allocated = $record->lines()->sum('amount_minor');
                $other = $budget->scopes()->whereKeyNot($id)->sum('amount_minor');
                if ($other + $amount > $budget->amount_minor) {
                    throw ValidationException::withMessages(['amount' => 'Head office and project allocations exceed the main budget.']);
                }
            } elseif ($level === 'line') {
                $scopeId = FinanceBudgetLine::findOrFail($id)->scope_id;
                $scope = FinanceBudgetScope::lockForUpdate()->findOrFail($scopeId);
                $record = $scope->lines()->lockForUpdate()->findOrFail($id);
                $allocated = 0;
                $used = app(BudgetLedger::class)->lineSummary($record)['used_minor'];
                $other = $scope->lines()->whereKeyNot($id)->sum('amount_minor');
                if ($other + $amount > $scope->amount_minor) {
                    throw ValidationException::withMessages(['amount' => 'Total department allocation exceeds the HO budget or project.']);
                }
                if ($amount < $used) {
                    throw ValidationException::withMessages(['amount' => 'Budgets should not be less than recorded realization and commitment.']);
                }
            } else {
                abort(404);
            }
            if ($record->version !== $version) {
                throw ValidationException::withMessages(['amount' => 'Budget changed. Reopen data before saving.']);
            }
            if ($amount < $allocated) {
                throw ValidationException::withMessages(['amount' => 'Budgets should not be smaller than any known allocation.']);
            }
            $before = $record->getAttributes();
            $record->amount_minor = $amount;
            $record->version++;
            if ($level === 'budget') {
                $record->updated_by = $actor->id;
            }
            $record->save();
            app(Workflow::class)->audit($actor, $record, 'ubah_anggaran', ['before' => $before, 'after' => $record->getAttributes()]);
        }, 3);
    }

    public function deleteScope(User $actor, int $scopeId, int $version): void
    {
        $this->allowed($actor);
        DB::transaction(function () use ($actor, $scopeId, $version): void {
            $scope = FinanceBudgetScope::lockForUpdate()->findOrFail($scopeId);
            if ($scope->version !== $version) {
                throw ValidationException::withMessages(['scope' => 'Budget changed. Reopen data before saving.']);
            }
            if ($scope->lines()->exists()) {
                throw ValidationException::withMessages(['scope' => 'Remove department allocations in this scope before deleting it.']);
            }
            $before = $scope->getAttributes();
            app(Workflow::class)->audit($actor, $scope, 'hapus_alokasi_ho_project', ['before' => $before]);
            $scope->delete();
        }, 3);
    }

    public function deleteLine(User $actor, int $lineId, int $version): void
    {
        $this->allowed($actor);
        DB::transaction(function () use ($actor, $lineId, $version): void {
            $line = FinanceBudgetLine::lockForUpdate()->findOrFail($lineId);
            if ($line->version !== $version) {
                throw ValidationException::withMessages(['line' => 'Budget changed. Reopen data before saving.']);
            }
            if ($line->procurementRequests()->exists() || $line->travelDocuments()->exists()) {
                throw ValidationException::withMessages(['line' => 'This department allocation is already used by a PR/SR or SPD and cannot be deleted.']);
            }
            $before = $line->getAttributes();
            app(Workflow::class)->audit($actor, $line, 'hapus_alokasi_departemen', ['before' => $before]);
            $line->delete();
        }, 3);
    }

    public function transferLine(User $actor, int $budgetId, array $input): void
    {
        $this->allowed($actor);
        $data = Validator::make($input, [
            'source_line_id' => 'required|integer|exists:finance_budget_lines,id',
            'target_line_id' => 'required|integer|different:source_line_id|exists:finance_budget_lines,id',
            'amount' => 'required',
        ])->validate();
        $amount = Decimal::parse($data['amount']);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Transfer amount must be more than zero.']);
        }

        DB::transaction(function () use ($actor, $budgetId, $data, $amount): void {
            $budget = FinanceBudget::lockForUpdate()->findOrFail($budgetId);
            $sourceId = (int) $data['source_line_id'];
            $targetId = (int) $data['target_line_id'];
            $orderedLineIds = $sourceId < $targetId ? [$sourceId, $targetId] : [$targetId, $sourceId];
            $lockedLines = FinanceBudgetLine::with('scope')->whereIn('id', $orderedLineIds)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $source = $lockedLines->get($sourceId);
            $target = $lockedLines->get($targetId);
            if (! $source || ! $target || $source->scope->budget_id !== $budget->id || $target->scope->budget_id !== $budget->id) {
                throw ValidationException::withMessages(['source_line_id' => 'Source and target allocations must belong to the selected budget.']);
            }

            $available = app(BudgetLedger::class)->lineSummary($source)['available_minor'];
            if ($amount > $available || $source->amount_minor - $amount < 0) {
                throw ValidationException::withMessages(['amount' => 'Transfer amount exceeds the available balance of the source allocation.']);
            }

            $crossScope = $source->scope_id !== $target->scope_id;
            if ($crossScope) {
                $orderedScopeIds = $source->scope_id < $target->scope_id
                    ? [$source->scope_id, $target->scope_id]
                    : [$target->scope_id, $source->scope_id];
                $lockedScopes = FinanceBudgetScope::whereIn('id', $orderedScopeIds)
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $sourceScope = $lockedScopes->get($source->scope_id);
                $targetScope = $lockedScopes->get($target->scope_id);

                $sourceScope->amount_minor -= $amount;
                $sourceScope->version++;
                $sourceScope->save();

                $targetScope->amount_minor += $amount;
                $targetScope->version++;
                $targetScope->save();
            }

            $sourceBefore = $source->amount_minor;
            $targetBefore = $target->amount_minor;
            $source->amount_minor -= $amount;
            $source->version++;
            $source->save();

            $target->amount_minor += $amount;
            $target->version++;
            $target->save();

            app(Workflow::class)->audit($actor, $budget, 'realokasi_anggaran', [
                'budget_id' => $budget->id,
                'source_line_id' => $source->id,
                'target_line_id' => $target->id,
                'amount_minor' => $amount,
                'cross_scope' => $crossScope,
                'source_before_minor' => $sourceBefore,
                'source_after_minor' => $source->amount_minor,
                'target_before_minor' => $targetBefore,
                'target_after_minor' => $target->amount_minor,
            ]);
        }, 3);
    }
}
