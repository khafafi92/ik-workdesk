<?php

namespace App\Filament\Pages;

use App\Filament\LocalizedPage as Page;
use App\Models\Department;
use App\Models\TravelApprovalPolicy;
use App\Models\User;
use App\Services\ApprovalRequester;
use App\Services\Finance\RequestApprovals;
use App\Services\Travel\TravelAccess;
use App\Services\Travel\TravelApprovalPolicies;
use Filament\Notifications\Notification;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class TravelApprovalRules extends Page
{
    use WithPagination;

    public const DOCUMENTS = ['travel' => 'ALL', 'SPD' => 'SPD', 'LPJ' => 'LPJ'];

    public string $approvalDocument = 'travel';

    protected static ?string $slug = 'perjalanan-dinas/master-approval';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'livewire.scm-travel-approval-settings';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public int $version = 0;

    public array $rule = [];

    public string $companyFilter = '';

    public string $signerSearch = '';

    public static function canAccess(): bool
    {
        return self::canConfigureTravel() || RequestApprovals::canConfigure(auth()->user());
    }

    private static function canConfigureTravel(): bool
    {
        return TravelAccess::has(auth()->user(), 'travel.configure');
    }

    public function mount(bool $embedded = false, string $approvalDocument = 'travel'): void
    {
        if (! $embedded) {
            $document = request()->query('dokumen', 'travel');
            if ($document === 'travel' && ! self::canConfigureTravel()) {
                $document = 'payment_request';
            }
            abort_unless(is_string($document) && isset(self::DOCUMENTS[$document]) ? self::canConfigureTravel()
                : is_string($document) && isset(MasterApproval::FINANCE_APPROVAL_DOCUMENTS[$document])
                    && RequestApprovals::canConfigure(auth()->user()), 403);
            $this->redirect(MasterApproval::getUrl(['dokumen' => $document]));

            return;
        }

        abort_unless(self::canConfigureTravel(), 403);
        abort_unless(isset(self::DOCUMENTS[$approvalDocument]), 422);
        $this->approvalDocument = $approvalDocument;
        $this->newRule();
    }

    public function updatedApprovalDocument(): void
    {
        abort_unless(self::canConfigureTravel(), 403);
        if (! isset(self::DOCUMENTS[$this->approvalDocument])) {
            abort_unless(RequestApprovals::canConfigure(auth()->user()), 403);
            $this->dispatch('switch-approval-document', document: $this->approvalDocument);

            return;
        }
        if ($this->editingId !== null) {
            $this->newRule();
        }
        $this->rule['document_kind'] = self::DOCUMENTS[$this->approvalDocument];
        $this->resetValidation();
    }

    public function updatedCompanyFilter(): void
    {
        $this->resetPage('travelApprovalPage');
    }

    public function newRule(): void
    {
        abort_unless(self::canConfigureTravel(), 403);
        $this->editingId = null;
        $this->version = 0;
        $this->rule = TravelApprovalPolicies::defaults();
        $this->rule['document_kind'] = self::DOCUMENTS[$this->approvalDocument];
        $this->signerSearch = '';
        $this->resetValidation();
    }

    public function editRule(int $id): void
    {
        abort_unless(self::canConfigureTravel(), 403);
        $rule = TravelApprovalPolicy::findOrFail($id);
        $this->editingId = $rule->id;
        $this->version = $rule->version;
        $this->rule = [...TravelApprovalPolicies::defaults(), ...$rule->only(array_keys(TravelApprovalPolicies::defaults()))];
        $this->approvalDocument = array_search($rule->document_kind, self::DOCUMENTS, true);
        $this->resetValidation();
    }

    public function copyRule(int $id): void
    {
        $this->editRule($id);
        $this->editingId = null;
        $this->version = 0;
    }

    public function saveRule(): void
    {
        abort_unless(self::canConfigureTravel(), 403);
        abort_unless(isset(self::DOCUMENTS[$this->approvalDocument]), 422);
        $this->rule['document_kind'] = self::DOCUMENTS[$this->approvalDocument];
        app(TravelApprovalPolicies::class)->save(auth()->user(), $this->rule, $this->editingId, $this->version);
        $this->newRule();
        Notification::make()->title(__('SPD/LPJ approval rules saved'))->success()->send();
    }

    public function deleteRule(int $id, int $version): void
    {
        abort_unless(self::canConfigureTravel(), 403);
        app(TravelApprovalPolicies::class)->delete(auth()->user(), $id, $version);
        if ($this->editingId === $id) {
            $this->newRule();
        }
        Notification::make()->title('Rule removed; documents are kept saved')->success()->send();
    }

    protected function getViewData(): array
    {
        abort_unless(self::canConfigureTravel(), 403);
        $missing = ! app(TravelApprovalPolicies::class)->installed();
        $users = User::with(['employee.department', 'roles.permissions', 'directPermissions'])->orderBy('name')->get();
        $signerOptions = array_fill_keys(['hr', 'finance', 'supervisor'], []);
        $eligibleCounts = array_fill_keys(['hr', 'finance', 'supervisor'], 0);
        $canAssignActive = TravelAccess::canArrangeDocument(auth()->user());
        $search = mb_strtolower(trim($this->signerSearch));
        foreach ($users as $user) {
            $label = implode(' - ', array_filter([$user->name, $user->employee?->position, $user->employee?->department?->name]));
            foreach (array_keys($signerOptions) as $role) {
                $reasons = [];
                if (! $user->isActiveForAccess()) {
                    $reasons[] = 'Account is disabled';
                } else {
                    if (! $canAssignActive && ! TravelAccess::approver($user)) {
                        $reasons[] = 'No SPD/LPJ permissions yet';
                    }
                    if ($role === 'hr' && ! TravelAccess::manager($user)) {
                        $reasons[] = 'Single is not at least a manager';
                    }
                }
                $eligibleCounts[$role] += (int) empty($reasons);
                if ($search !== '' && ! str_contains(mb_strtolower($label), $search) && (int) ($this->rule[$role.'_id'] ?? 0) !== (int) $user->id) {
                    continue;
                }
                $signerOptions[$role][$user->id] = ['label' => $label.($reasons ? ' ('.implode('; ', $reasons).')' : ''), 'disabled' => ! empty($reasons)];
            }
        }
        $departments = Department::where(fn ($query) => $query->where('is_active', true)
            ->when($this->editingId, fn ($same) => $same->orWhere('id', $this->rule['department_id'] ?? null)))->orderBy('name')->pluck('name', 'id')->all();
        $rules = $missing ? null : TravelApprovalPolicy::with(['department', 'hr', 'finance', 'supervisor'])
            ->when($this->companyFilter !== '', fn ($query) => $query->where('company', $this->companyFilter))->orderBy('company')->orderBy('department_id')->orderBy('document_kind')->paginate(15, pageName: 'travelApprovalPage');

        $policyRequesters = ApprovalRequester::options($users);

        return compact('missing', 'signerOptions', 'eligibleCounts', 'departments', 'rules', 'canAssignActive', 'policyRequesters');
    }
}
