<?php

namespace App\Filament\Pages;

use App\Filament\LocalizedPage as Page;
use App\Models\Department;
use App\Models\FinanceBudgetApprovalPolicy;
use App\Models\Scm\ApprovalPolicy;
use App\Models\Scm\CbeApprovalPolicy;
use App\Models\Scm\PoApprovalPolicy;
use App\Models\User;
use App\Services\ApprovalRequester;
use App\Services\Finance\BudgetApprovalPolicies;
use App\Services\ModuleAccessService;
use App\Services\Scm\Access;
use App\Services\Scm\ApprovalPolicies;
use App\Services\Scm\CbeApprovals;
use App\Services\Scm\PoApprovals;
use App\Services\Travel\TravelAccess;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use UnitEnum;

class MasterApproval extends Page
{
    protected static ?string $slug = 'pengaturan-sistem/master-approval';

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan Sistem';

    protected static ?string $title = 'Master Approval';

    protected string $view = 'filament.pages.master-approval';

    public array $approvalPolicy = [];

    #[Locked]
    public ?int $editingApprovalPolicyId = null;

    public string $approvalPolicyError = '';

    public string $approvalDocument = 'PRSR';

    public const REQUEST_DOCUMENTS = ['PRSR' => 'ALL', 'PR' => 'PR', 'SR' => 'SR'];

    public const FINANCE_APPROVAL_DOCUMENTS = [
        'payment_request' => ['payment', 'APCA', 'Payment Request APCA'],
        'reimbursement' => ['reimbursement', 'APCA', 'Form Reimbursement APCA'],
        'payment' => ['payment', 'KPMOG', 'Payment Voucher (PV) KPMOG'],
        'expense_report' => ['payment', 'KPMOG', 'Expense Report (ER) KPMOG'],
    ];

    public array $cbeApprovalPolicy = ['company' => 'KPMOG', 'need_type' => 'HO', 'acknowledger_id' => '', 'crosschecker_id' => '', 'approver_id' => '', 'version' => 0];

    public array $poApprovalPolicy = ['company' => 'KPMOG', 'buyer_id' => '', 'buyer_position' => '', 'second_buyer_id' => '', 'second_buyer_position' => '', 'version' => 0];

    public array $budgetApprovalPolicy = ['company' => 'KPMOG', 'need_type' => 'HO', 'finance_manager_id' => '', 'cbo_id' => '', 'coo_id' => '', 'version' => 0];

    public static function canAccess(): bool
    {
        return (Access::has(auth()->user(), 'scm.configure') || TravelAccess::has(auth()->user(), 'travel.configure'))
            && app(ModuleAccessService::class)->isNavigationGroupEnabled(ScmProcurement::getNavigationGroup());
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public function mount(): void
    {
        $this->approvalPolicy = ApprovalPolicies::defaults();
        $document = request()->query('dokumen');
        if (is_string($document) && isset(TravelApprovalRules::DOCUMENTS[$document]) && TravelAccess::has(auth()->user(), 'travel.configure')) {
            $this->approvalDocument = $document;

            return;
        }
        if (! Access::has(auth()->user(), 'scm.configure')) {
            abort_unless(TravelAccess::has(auth()->user(), 'travel.configure'), 403);
            $this->approvalDocument = 'travel';

            return;
        }

        if (is_string($document) && self::isScmDocument($document)) {
            $this->approvalDocument = $document;
            $this->updatedApprovalDocument();
        }
    }

    private static function isScmDocument(string $document): bool
    {
        return isset(self::REQUEST_DOCUMENTS[$document]) || isset(self::FINANCE_APPROVAL_DOCUMENTS[$document])
            || in_array($document, ['CBE', 'PO', 'SO', 'BUDGET'], true);
    }

    public function updatedApprovalDocument(): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        abort_unless(self::isScmDocument($this->approvalDocument)
            || (isset(TravelApprovalRules::DOCUMENTS[$this->approvalDocument]) && TravelAccess::has(auth()->user(), 'travel.configure')), 422);
        if (isset(self::REQUEST_DOCUMENTS[$this->approvalDocument])) {
            if ($this->editingApprovalPolicyId !== null) {
                $this->newApprovalPolicy();
            }
            $this->approvalPolicy['request_kind'] = self::REQUEST_DOCUMENTS[$this->approvalDocument];
            $this->approvalPolicyError = '';
            $this->resetValidation();

            return;
        }
        $this->newApprovalPolicy();
        if ($this->approvalDocument === 'CBE') {
            $this->newCbeApprovalPolicy();
        } elseif (in_array($this->approvalDocument, ['PO', 'SO'], true)) {
            $this->newPoApprovalPolicy();
        } elseif ($this->approvalDocument === 'BUDGET') {
            $this->newBudgetApprovalPolicy();
        }
    }

    public function newBudgetApprovalPolicy(): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalDocument = 'BUDGET';
        $this->budgetApprovalPolicy = BudgetApprovalPolicies::defaults();
        $this->resetValidation();
    }

    public function editBudgetApprovalPolicy(int $id): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalDocument = 'BUDGET';
        $this->budgetApprovalPolicy = FinanceBudgetApprovalPolicy::findOrFail($id)->only(array_keys(BudgetApprovalPolicies::defaults()));
        $this->resetValidation();
    }

    public function saveBudgetApprovalPolicy(): void
    {
        app(BudgetApprovalPolicies::class)->save(auth()->user(), $this->budgetApprovalPolicy);
        $this->newBudgetApprovalPolicy();
        $this->success('Aturan persetujuan anggaran tersimpan.');
    }

    public function newPoApprovalPolicy(): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalDocument = $this->approvalDocument === 'SO' ? 'SO' : 'PO';
        $this->poApprovalPolicy = PoApprovals::defaults();
        $this->resetValidation();
    }

    public function editPoApprovalPolicy(int $id): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalDocument = $this->approvalDocument === 'SO' ? 'SO' : 'PO';
        $this->poApprovalPolicy = PoApprovalPolicy::findOrFail($id)->only(array_keys(PoApprovals::defaults()));
        $this->resetValidation();
    }

    public function savePoApprovalPolicy(): void
    {
        app(PoApprovals::class)->savePolicy(auth()->user(), $this->poApprovalPolicy);
        $this->newPoApprovalPolicy();
        $this->success('Master Approval PO tersimpan.');
    }

    public function editCbeApprovalPolicy(int $id): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalDocument = 'CBE';
        $this->cbeApprovalPolicy = CbeApprovalPolicy::findOrFail($id)->only(array_keys(CbeApprovals::defaults()));
        $this->resetValidation();
    }

    public function newCbeApprovalPolicy(): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalDocument = 'CBE';
        $this->cbeApprovalPolicy = CbeApprovals::defaults();
        $this->resetValidation();
    }

    public function deleteCbeApprovalPolicy(int $id, int $version): void
    {
        app(CbeApprovals::class)->deletePolicy(auth()->user(), $id, $version);
        $this->newCbeApprovalPolicy();
        $this->success('Aturan CBE dihapus. Persetujuan yang sudah diajukan tetap tersimpan.');
    }

    public function saveCbeApprovalPolicy(): void
    {
        app(CbeApprovals::class)->savePolicy(auth()->user(), $this->cbeApprovalPolicy);
        $this->newCbeApprovalPolicy();
        $this->success('Aturan CBE pada Master Approval tersimpan. CBE yang sudah diajukan tetap memakai penugasan sebelumnya.');
    }

    public function newApprovalPolicy(): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->editingApprovalPolicyId = null;
        $this->approvalPolicy = ApprovalPolicies::defaults();
        $this->approvalPolicy['request_kind'] = self::REQUEST_DOCUMENTS[$this->approvalDocument] ?? 'ALL';
        $this->approvalPolicyError = '';
        $this->resetValidation();
    }

    public function editApprovalPolicy(int $id): void
    {
        $this->loadApprovalPolicy($id, false);
    }

    private function loadApprovalPolicy(int $id, bool $copy): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalPolicy = ApprovalPolicy::findOrFail($id)->only(array_keys(ApprovalPolicies::defaults()));
        $this->approvalDocument = array_search($this->approvalPolicy['request_kind'], self::REQUEST_DOCUMENTS, true);
        $this->editingApprovalPolicyId = $copy ? null : $id;
        if ($copy) {
            $this->approvalPolicy['version'] = 0;
        }
        $this->approvalPolicy['decision_modes'] ??= ApprovalPolicies::DEFAULT_DECISIONS;
        $this->approvalPolicyError = '';
        $this->resetValidation();
        $this->dispatch('scm-focus', id: $copy ? 'scm-approvalPolicy-requester_id' : 'scm-approvalPolicy-supervisor_id');
    }

    public function saveApprovalPolicy(): void
    {
        abort_unless(isset(self::REQUEST_DOCUMENTS[$this->approvalDocument]), 422);
        $this->approvalPolicy['request_kind'] = self::REQUEST_DOCUMENTS[$this->approvalDocument];
        try {
            app(ApprovalPolicies::class)->save(auth()->user(), $this->approvalPolicy, $this->editingApprovalPolicyId);
        } catch (ValidationException $exception) {
            $this->approvalPolicyError = collect($exception->errors())->flatten()->first();
            throw $exception;
        }
        $this->newApprovalPolicy();
        $this->success('Master approval tersimpan. Pengajuan yang sudah berjalan tetap memakai penugasan sebelumnya.');
    }

    public function deleteApprovalPolicy(int $id, int $version): void
    {
        app(ApprovalPolicies::class)->delete(auth()->user(), $id, $version);
        $this->newApprovalPolicy();
        $this->success('Master approval dihapus. Pengajuan yang sudah berjalan tetap memakai penugasan sebelumnya.');
    }

    public function copyApprovalPolicy(int $id): void
    {
        $this->loadApprovalPolicy($id, true);
    }

    public function updated(string $property): void
    {
        if ($property === 'approvalPolicy.need_type') {
            $this->approvalPolicy['require_ho_cbo'] = true;
            $this->approvalPolicy['use_amount_escalation'] = $this->approvalPolicy['need_type'] === 'HO';
            $this->approvalPolicy['crosscheck_mode'] = $this->approvalPolicy['need_type'] === 'HO' ? 'above_limit' : 'always';
            $this->approvalPolicy['high_approver_id'] = '';
            if ($this->approvalPolicy['need_type'] === 'PROJECT') {
                foreach (['supervisor_id', 'acknowledger_id', 'crosschecker_id', 'approver_id'] as $field) {
                    $signer = filled($this->approvalPolicy[$field] ?? null) ? User::find($this->approvalPolicy[$field]) : null;
                    if ($signer && app(ApprovalPolicies::class)->isCbo($signer)) {
                        $this->approvalPolicy[$field] = '';
                    }
                }
            }
        }
    }

    private function success(string $message): void
    {
        Notification::make()->title(__($message))->success()->send();
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $configure = Access::has($user, 'scm.configure');
        $configureTravel = TravelAccess::has($user, 'travel.configure');
        $data = compact('configure', 'configureTravel');
        $document = $this->approvalDocument;
        if (isset(TravelApprovalRules::DOCUMENTS[$document])) {
            abort_unless($configureTravel, 403);

            return $data;
        }

        abort_unless($configure && self::isScmDocument($document), 403);
        if (isset(self::FINANCE_APPROVAL_DOCUMENTS[$document])) {
            return $data;
        }

        $accounts = User::with(['employee.department', 'roles'])->orderBy('name')->get();
        $active = $accounts->filter(fn ($account) => $account->isActiveForAccess());
        if ($document === 'CBE') {
            return $data + [
                'approvalUsers' => $active->pluck('name', 'id'),
                'cbeApprovalPolicies' => CbeApprovalPolicy::with(['acknowledger', 'crosschecker', 'approver'])->orderBy('company')->orderBy('need_type')->get(),
            ];
        }
        if (in_array($document, ['PO', 'SO'], true)) {
            $available = Schema::hasTable('scm_po_approval_policies') && Schema::hasColumn('scm_po_approval_policies', 'second_buyer_id');

            return $data + [
                'poPolicyUsers' => $active->pluck('name', 'id')->all(),
                'poApprovalAvailable' => $available,
                'poApprovalPolicies' => $available ? PoApprovalPolicy::with(['buyer', 'secondBuyer'])->orderBy('company')->get() : collect(),
            ];
        }
        if ($document === 'BUDGET') {
            $available = Schema::hasTable('finance_budget_approval_policies');

            return $data + [
                'poPolicyUsers' => $active->pluck('name', 'id')->all(),
                'budgetApprovalAvailable' => $available,
                'budgetApprovalPolicies' => $available ? FinanceBudgetApprovalPolicy::with(['financeManager', 'cbo', 'coo'])->orderBy('company')->orderBy('need_type')->get() : collect(),
            ];
        }

        return $data + [
            'departments' => Department::whereIn('id', $user->accessibleDepartmentIds())->pluck('name', 'id'),
            'approvalPolicies' => ApprovalPolicy::with(['department', 'supervisor', 'acknowledger', 'crosschecker', 'approver', 'highApprover'])->orderBy('need_type')->orderBy('company')->orderBy('department_id')->orderBy('requester_id')->get(),
            'policyRequesters' => ApprovalRequester::options($accounts),
            'policyUsers' => $active
                ->reject(fn ($account) => ($this->approvalPolicy['need_type'] ?? 'HO') === 'PROJECT' && app(ApprovalPolicies::class)->isCbo($account))
                ->mapWithKeys(fn ($account) => [$account->id => $account->name.(filled($account->employee?->position) ? ' ('.$account->employee->position.')' : '')])->all(),
        ];
    }
}
