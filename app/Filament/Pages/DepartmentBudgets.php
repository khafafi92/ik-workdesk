<?php

namespace App\Filament\Pages;

use App\Models\FinanceBudgetLine;
use App\Services\Finance\BudgetLedger;
use App\Services\Scm\Access;
use Filament\Pages\Page;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use UnitEnum;

class DepartmentBudgets extends Page
{
    use WithPagination;

    protected static ?string $slug = 'permintaan/anggaran-departemen';

    protected static ?string $title = 'Department budget';

    protected static ?string $navigationLabel = 'Department budget';

    protected static string|UnitEnum|null $navigationGroup = 'Permintaan';

    protected string $view = 'filament.pages.department-budgets';

    public string $companyFilter = '';

    public string $yearFilter = '';

    public string $needTypeFilter = '';

    public string $search = '';

    #[Locked]
    public int $selectedLineId = 0;

    public static function canAccess(): bool
    {
        return Access::has(auth()->user(), 'scm.request');
    }

    public function updatedCompanyFilter(): void
    {
        $this->resetPage();
    }

    public function updatedYearFilter(): void
    {
        $this->resetPage();
    }

    public function updatedNeedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('companyFilter', 'yearFilter', 'needTypeFilter', 'search');
        $this->resetPage();
    }

    public function selectLine(int $lineId): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->selectedLineId === $lineId) {
            $this->selectedLineId = 0;

            return;
        }
        $user = auth()->user();
        FinanceBudgetLine::query()
            ->when(! $user->isSystemAdministrator(), fn ($query) => $query->whereIn('department_id', $user->accessibleDepartmentIds()))
            ->findOrFail($lineId);
        $this->selectedLineId = $lineId;
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $missing = ! Schema::hasTable('finance_budget_lines') || ! Schema::hasTable('finance_budget_scopes')
            || ! Schema::hasTable('finance_budgets') || ! Schema::hasColumn('finance_budgets', 'currency');
        $user = auth()->user();
        $baseQuery = $missing ? null : FinanceBudgetLine::query()
            ->with(['scope.budget', 'scope.project', 'department', 'account'])
            ->when(! $user->isSystemAdministrator(), fn ($query) => $query->whereIn('department_id', $user->accessibleDepartmentIds()));

        $years = $missing ? collect() : (clone $baseQuery)
            ->join('finance_budget_scopes', 'finance_budget_scopes.id', '=', 'finance_budget_lines.scope_id')
            ->join('finance_budgets', 'finance_budgets.id', '=', 'finance_budget_scopes.budget_id')
            ->distinct()->orderByDesc('finance_budgets.year')->pluck('finance_budgets.year');

        $lines = $missing ? new LengthAwarePaginator([], 0, 15) : (clone $baseQuery)
            ->when($this->companyFilter !== '', fn ($query) => $query->whereHas('scope.budget', fn ($b) => $b->where('company', $this->companyFilter)))
            ->when($this->yearFilter !== '', fn ($query) => $query->whereHas('scope.budget', fn ($b) => $b->where('year', (int) $this->yearFilter)))
            ->when($this->needTypeFilter !== '', fn ($query) => $query->whereHas('scope', fn ($s) => $s->where('need_type', $this->needTypeFilter)))
            ->when(trim($this->search) !== '', function ($query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(function ($sub) use ($term): void {
                    $sub->whereHas('department', fn ($d) => $d->where('name', 'like', $term))
                        ->orWhereHas('account', fn ($a) => $a->where('code', 'like', $term)->orWhere('name', 'like', $term))
                        ->orWhereHas('scope.project', fn ($p) => $p->where('code', 'like', $term)->orWhere('name', 'like', $term));
                });
            })
            ->orderByDesc('id')->paginate(15);

        $ledger = $missing ? null : app(BudgetLedger::class);
        if (! $missing) {
            $lines->getCollection()->transform(function (FinanceBudgetLine $line) use ($ledger): FinanceBudgetLine {
                $line->setAttribute('budget_usage', $ledger->lineSummary($line));

                return $line;
            });
        }

        $selectedLine = null;
        $selectedUsage = null;
        $selectedEntries = collect();
        if (! $missing && $this->selectedLineId) {
            $selectedLine = (clone $baseQuery)->find($this->selectedLineId);
            if ($selectedLine) {
                $selectedUsage = $ledger->lineSummary($selectedLine);
                $selectedEntries = $ledger->lineEntries($selectedLine);
            } else {
                $this->selectedLineId = 0;
            }
        }

        return compact('missing', 'lines', 'years', 'selectedLine', 'selectedUsage', 'selectedEntries');
    }
}
