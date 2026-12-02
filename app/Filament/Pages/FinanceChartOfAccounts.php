<?php

namespace App\Filament\Pages;

use App\Exports\FinanceChartOfAccountsExport;
use App\Filament\LocalizedPage as Page;
use App\Models\FinanceAccount;
use App\Services\Finance\ChartOfAccountsImportService;
use App\Services\Scm\Access;
use App\Services\Scm\Workflow;
use Filament\Notifications\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use UnitEnum;

class FinanceChartOfAccounts extends Page
{
    use WithFileUploads, WithPagination;

    protected static ?string $slug = 'finance/master-coa';

    protected static ?string $title = 'Master COA';

    protected static ?string $navigationLabel = 'Master COA';

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected string $view = 'filament.pages.finance-chart-of-accounts';

    #[Locked]
    public int $accountId = 0;

    #[Locked]
    public int $accountVersion = 0;

    public array $account = ['company' => '', 'code' => '', 'name' => '', 'parent_id' => '', 'is_active' => true];

    public string $companyFilter = '';

    public string $search = '';

    public $importFile = null;

    public string $importCompany = '';

    public ?array $importSummary = null;

    public static function canAccess(): bool
    {
        return Access::has(auth()->user(), 'finance.coa.manage');
    }

    public function updatedCompanyFilter(): void
    {
        $this->resetPage();
    }

    public function selectCompany(string $company): void
    {
        $valid = $company === '' || array_key_exists($company, config('scm.companies', []));
        $this->companyFilter = $valid ? $company : '';
        $this->importCompany = $this->companyFilter;
        $this->resetPage();
        if ($this->accountId === 0) {
            $this->account['company'] = $this->companyFilter;
            $this->account['parent_id'] = '';
        }
    }

    public function exportCoa()
    {
        abort_unless(static::canAccess(), 403);
        $suffix = $this->companyFilter !== '' ? strtolower($this->companyFilter) : 'all';

        return Excel::download(new FinanceChartOfAccountsExport($this->companyFilter, $this->search), "master-coa-{$suffix}.xlsx");
    }

    public function downloadImportTemplate()
    {
        abort_unless(static::canAccess(), 403);

        return Excel::download(new FinanceChartOfAccountsExport('', '', true), 'template-import-coa.xlsx');
    }

    public function importCoa(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate([
            'importCompany' => ['nullable', 'string', Rule::in(array_keys(config('scm.companies', [])))],
            'importFile' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ], [], [
            'importCompany' => __('Company'),
            'importFile' => __('COA file'),
        ]);

        $summary = app(ChartOfAccountsImportService::class)->import(
            $this->importFile,
            auth()->user(),
            $this->importCompany,
        );

        $this->importSummary = $summary;
        $this->reset('importFile');
        $this->resetPage();

        Notification::make()
            ->title(__('COA import finished: :created created, :existing existing skipped.', [
                'created' => $summary['created'],
                'existing' => $summary['skippedExisting'],
            ]))
            ->success()
            ->send();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedAccountCompany(): void
    {
        $this->account['parent_id'] = '';
    }

    public function newAccount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->accountId = $this->accountVersion = 0;
        $this->reset('account');
        $this->account['company'] = $this->companyFilter;
        $this->resetValidation();
    }

    public function editAccount(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $account = FinanceAccount::findOrFail($id);
        $this->accountId = $account->id;
        $this->accountVersion = $account->version;
        $this->account = $account->only(['company', 'code', 'name', 'parent_id', 'is_active']);
        $this->resetValidation();
    }

    public function saveAccount(): void
    {
        abort_unless(static::canAccess(), 403);
        $input = $this->account;
        $input['code'] = mb_strtoupper(trim((string) ($input['code'] ?? '')));
        $input['name'] = trim((string) ($input['name'] ?? ''));
        $input['parent_id'] = ($input['parent_id'] ?? '') === '' ? null : $input['parent_id'];
        $data = Validator::make($input, [
            'company' => ['required', Rule::in(array_keys(config('scm.companies')))],
            'code' => ['required', 'string', 'max:100', Rule::unique('finance_accounts')->where('company', $input['company'] ?? '')->ignore($this->accountId ?: null)],
            'name' => 'required|string|max:255', 'parent_id' => 'nullable|integer|exists:finance_accounts,id', 'is_active' => 'required|boolean',
        ], [], ['company' => 'Company', 'code' => 'Kode COA', 'name' => 'Account name'])->validate();

        DB::transaction(function () use ($data): void {
            $old = $this->accountId ? FinanceAccount::findOrFail($this->accountId) : null;
            $companies = array_values(array_unique(array_filter([$data['company'], $old?->company])));
            sort($companies);
            $locks = DB::table('finance_account_hierarchy_locks')->whereIn('company', $companies)->orderBy('company')->lockForUpdate()->get();
            if ($locks->count() !== count($companies)) {
                throw ValidationException::withMessages(['account' => 'The COA company\'s arrangement is incomplete.']);
            }
            $account = $this->accountId ? FinanceAccount::lockForUpdate()->findOrFail($this->accountId) : new FinanceAccount;
            if ($this->accountId && $account->version !== $this->accountVersion) {
                throw ValidationException::withMessages(['account' => 'Data COA changed. Reopen account before saving.']);
            }
            if ($account->exists && $account->company !== $data['company']
                && ($account->children()->exists() || (Schema::hasTable('finance_budget_lines') && DB::table('finance_budget_lines')->where('account_id', $account->id)->exists()))) {
                throw ValidationException::withMessages(['company' => 'Account companies that have derivatives or budget allocation cannot be changed.']);
            }
            $all = FinanceAccount::where('company', $data['company'])->get()->keyBy('id');
            $parent = $data['parent_id'] ? $all->get((int) $data['parent_id']) : null;
            if ($data['parent_id'] && ! $parent) {
                throw ValidationException::withMessages(['parent_id' => 'The COA parent must be from the same company.']);
            }
            $depth = 1;
            $seen = [];
            while ($parent) {
                if ((int) $parent->id === (int) $account->id || isset($seen[$parent->id])) {
                    throw ValidationException::withMessages(['parent_id' => 'The selected parent would create a circular account hierarchy.']);
                }
                $seen[$parent->id] = true;
                $depth++;
                $parent = $parent->parent_id ? $all->get((int) $parent->parent_id) : null;
            }
            $descendants = [(int) $account->id];
            $subtreeDepth = 0;
            if ($account->exists) {
                while (true) {
                    $next = $all->filter(fn ($item) => in_array((int) $item->parent_id, $descendants, true) && $item->parent_id !== null)->pluck('id')->map(fn ($id) => (int) $id)->all();
                    if (! $next) {
                        break;
                    }
                    $subtreeDepth++;
                    if ($subtreeDepth > 3) {
                        throw ValidationException::withMessages(['parent_id' => 'Invalid COA hierarchy.']);
                    }
                    $descendants = $next;
                }
            }
            if ($depth + $subtreeDepth > 3) {
                throw ValidationException::withMessages(['parent_id' => 'COA maximum three levels including the parent account.']);
            }
            $before = $account->exists ? $account->getAttributes() : null;
            $account->fill($data);
            $account->created_by ??= auth()->id();
            $account->updated_by = auth()->id();
            $account->version = $account->exists ? $account->version + 1 : 1;
            $account->save();
            app(Workflow::class)->audit(auth()->user(), $account, 'simpan_coa', ['before' => $before, 'after' => $account->getAttributes()]);
        });
        $this->newAccount();
        Notification::make()->title(__('COA\'s saved.'))->success()->send();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $missing = ! Schema::hasTable('finance_accounts') || ! Schema::hasColumn('finance_accounts', 'parent_id') || ! Schema::hasTable('finance_account_hierarchy_locks');
        $loadError = false;
        $companyCounts = [];
        try {
            $accounts = $missing ? new LengthAwarePaginator([], 0, 15) : FinanceAccount::with('parent.parent')
                ->when($this->companyFilter !== '', fn ($query) => $query->where('company', $this->companyFilter))
                ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($scope) => $scope
                    ->where('code', 'like', '%'.trim($this->search).'%')->orWhere('name', 'like', '%'.trim($this->search).'%')))
                ->orderBy('company')->orderBy('code')->paginate(15);
            $parents = $missing ? collect() : FinanceAccount::where('company', $this->account['company'] ?? '')->when($this->accountId, fn ($query) => $query->whereKeyNot($this->accountId))->orderBy('code')->get();
            if (! $missing) {
                $companyCounts = FinanceAccount::query()
                    ->selectRaw('company, COUNT(*) as total')
                    ->groupBy('company')
                    ->pluck('total', 'company')
                    ->map(fn ($total): int => (int) $total)
                    ->all();
            }
        } catch (QueryException $exception) {
            report($exception);
            $loadError = true;
            $accounts = new LengthAwarePaginator([], 0, 15);
            $parents = collect();
            $companyCounts = [];
        }

        return compact('accounts', 'parents', 'companyCounts', 'missing', 'loadError');
    }
}
