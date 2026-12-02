<?php

namespace App\Filament\Pages;

use App\Exports\FinanceBudgetUsageExport;
use App\Filament\LocalizedPage as Page;
use App\Models\Department;
use App\Models\FinanceAccount;
use App\Models\FinanceBudget;
use App\Models\FinanceBudgetLine;
use App\Models\FinanceBudgetScope;
use App\Models\Scm\ProjectNumbering;
use App\Services\Finance\BudgetMasters;
use App\Services\Finance\BudgetLedger;
use App\Services\Scm\Access;
use App\Services\Scm\Decimal;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Locked;
use Maatwebsite\Excel\Facades\Excel;
use UnitEnum;

class FinanceBudgets extends Page
{
    protected static ?string $slug = 'finance/master-anggaran';

    protected static ?string $title = 'Budget Settings';

    protected static ?string $navigationLabel = 'Budget Settings';

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected string $view = 'filament.pages.finance-budgets';

    #[Locked]
    public int $selectedBudget = 0;

    #[Locked]
    public string $editLevel = '';

    #[Locked]
    public int $editId = 0;

    #[Locked]
    public int $editVersion = 0;

    public string $editAmount = '';

    public array $budget = ['company' => '', 'year' => '', 'currency' => 'IDR', 'amount' => ''];

    public array $scope = ['need_type' => 'HO', 'project_numbering_id' => '', 'is_multi_year' => false, 'end_year' => '', 'amount' => ''];

    public array $line = ['scope_id' => '', 'department_id' => '', 'account_id' => '', 'amount' => ''];

    public array $transfer = ['source_line_id' => '', 'target_line_id' => '', 'amount' => ''];

    public static function canAccess(): bool
    {
        return Access::has(auth()->user(), 'finance.budget.manage');
    }

    public function updatedScopeNeedType(string $value): void
    {
        if ($value === 'HO') {
            $this->scope['project_numbering_id'] = '';
            $this->scope['is_multi_year'] = false;
            $this->scope['end_year'] = '';
        }
    }

    public function createBudget(): void
    {
        $record = app(BudgetMasters::class)->createBudget(auth()->user(), $this->budget);
        $this->reset('budget');
        $this->openBudget($record->id);
        Notification::make()->title(__('Main budgets are stored.'))->success()->send();
    }

    public function openBudget(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        FinanceBudget::findOrFail($id);
        $this->selectedBudget = $id;
        $this->reset('scope', 'line', 'transfer');
        $this->cancelEdit();
        $this->resetValidation();
    }

    public function editAmount(string $level, int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $record = match ($level) {
            'budget' => FinanceBudget::whereKey($this->selectedBudget)->findOrFail($id),
            'scope' => FinanceBudgetScope::where('budget_id', $this->selectedBudget)->findOrFail($id),
            'line' => FinanceBudgetLine::whereHas('scope', fn ($query) => $query->where('budget_id', $this->selectedBudget))->findOrFail($id),
            default => abort(404),
        };
        $this->editLevel = $level;
        $this->editId = $record->id;
        $this->editVersion = $record->version;
        $this->editAmount = Decimal::input($record->amount_minor);
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->editLevel = '';
        $this->editId = $this->editVersion = 0;
        $this->editAmount = '';
        $this->resetValidation();
    }

    public function saveAmount(): void
    {
        app(BudgetMasters::class)->updateAmount(auth()->user(), $this->editLevel, $this->editId, $this->editVersion, $this->editAmount);
        $this->cancelEdit();
        Notification::make()->title(__('Budget updated.'))->success()->send();
    }

    public function createScope(): void
    {
        app(BudgetMasters::class)->createScope(auth()->user(), $this->selectedBudget, $this->scope);
        $this->reset('scope');
        $this->resetValidation();
        Notification::make()->title(__('Ho or project allocation stored.'))->success()->send();
    }

    public function createLine(): void
    {
        abort_unless(static::canAccess(), 403);
        $scope = FinanceBudgetScope::where('budget_id', $this->selectedBudget)->findOrFail($this->line['scope_id']);
        app(BudgetMasters::class)->createLine(auth()->user(), $scope->id, $this->line);
        $this->reset('line');
        $this->resetValidation();
        Notification::make()->title(__('The department\'s allocation is stored.'))->success()->send();
    }

    public function deleteScope(int $scopeId, int $version): void
    {
        abort_unless(static::canAccess(), 403);
        $scope = FinanceBudgetScope::where('budget_id', $this->selectedBudget)->findOrFail($scopeId);
        app(BudgetMasters::class)->deleteScope(auth()->user(), $scope->id, $version);
        $this->cancelEdit();
        $this->resetValidation();
        Notification::make()->title(__('HO or project allocation deleted.'))->success()->send();
    }

    public function deleteLine(int $lineId, int $version): void
    {
        abort_unless(static::canAccess(), 403);
        $line = FinanceBudgetLine::whereHas('scope', fn ($query) => $query->where('budget_id', $this->selectedBudget))->findOrFail($lineId);
        app(BudgetMasters::class)->deleteLine(auth()->user(), $line->id, $version);
        $this->cancelEdit();
        $this->resetValidation();
        Notification::make()->title(__('Department allocation deleted.'))->success()->send();
    }

    public function transferLine(): void
    {
        abort_unless(static::canAccess(), 403);
        app(BudgetMasters::class)->transferLine(auth()->user(), $this->selectedBudget, $this->transfer);
        $this->reset('transfer');
        $this->cancelEdit();
        $this->resetValidation();
        Notification::make()->title(__('Budget reallocated.'))->success()->send();
    }

    public function exportBudget()
    {
        abort_unless(static::canAccess(), 403);
        $budget = FinanceBudget::with(['scopes.project', 'scopes.lines.department', 'scopes.lines.account'])
            ->findOrFail($this->selectedBudget);
        $report = app(BudgetLedger::class)->budgetReport($budget);
        $filename = sprintf(
            'budget-usage-%s-%d-%s.xlsx',
            strtolower($budget->company),
            $budget->year,
            strtolower($budget->currency),
        );

        return Excel::download(new FinanceBudgetUsageExport($budget, $report), $filename);
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $missing = ! Schema::hasTable('finance_budget_lines') || ! Schema::hasTable('finance_budget_scopes') || ! Schema::hasTable('finance_budgets')
            || ! Schema::hasTable('finance_accounts') || ! Schema::hasColumn('finance_budgets', 'currency');
        $budgets = $missing ? collect() : FinanceBudget::orderByDesc('year')->orderBy('company')->orderBy('currency')->get();
        $current = $missing || ! $this->selectedBudget ? null : FinanceBudget::with(['scopes.project', 'scopes.lines.department', 'scopes.lines.account'])->findOrFail($this->selectedBudget);
        $budgetReport = $current ? app(BudgetLedger::class)->budgetReport($current) : collect();
        $projects = $missing ? collect() : ProjectNumbering::where('is_active', true)->orderBy('code')->get();
        $departments = $missing ? collect() : Department::where('is_active', true)->orderBy('name')->get();
        $accounts = $current ? FinanceAccount::where('company', $current->company)->where('is_active', true)->orderBy('code')->get() : collect();

        return compact('missing', 'budgets', 'current', 'budgetReport', 'projects', 'departments', 'accounts');
    }
}
