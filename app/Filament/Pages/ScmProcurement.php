<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExportsDocumentList;
use App\Models\Department;
use App\Models\FinanceBudgetApprovalPolicy;
use App\Models\InventoryItem;
use App\Models\Scm\ApprovalPolicy;
use App\Models\Scm\ApprovalRoute;
use App\Models\Scm\Attachment;
use App\Models\Scm\Category;
use App\Models\Scm\CbeApprovalPolicy;
use App\Models\Scm\DocumentType;
use App\Models\Scm\LegalCase;
use App\Models\Scm\LegalItem;
use App\Models\Scm\PoApprovalPolicy;
use App\Models\Scm\Procurement;
use App\Models\Scm\ProjectNumbering;
use App\Models\Scm\Quotation;
use App\Models\Scm\Requirement;
use App\Models\Scm\Vendor;
use App\Models\Scm\VendorDocument;
use App\Models\Scm\VendorRegistration;
use App\Models\User;
use App\Services\Finance\BudgetApprovalPolicies;
use App\Services\Finance\BudgetLedger;
use App\Services\Inventory\InventoryCatalogue;
use App\Services\Scm\Access;
use App\Services\Scm\ApprovalPolicies;
use App\Services\Scm\Approvals;
use App\Services\Scm\CbeApprovals;
use App\Services\Scm\CbeRecommendation;
use App\Services\Scm\Decimal;
use App\Services\Scm\PoApprovals;
use App\Services\Scm\PurchaseOrders;
use App\Services\Scm\RequestNumbering;
use App\Services\Scm\Signatures;
use App\Services\Scm\Validation as Validator;
use App\Services\Scm\VendorDeletion;
use App\Services\Scm\VendorEnrollment;
use App\Services\Scm\VendorIdentity;
use App\Services\Scm\Workflow;
use App\Services\Travel\TravelAccess;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

class ScmProcurement extends Page
{
    use ExportsDocumentList, WithFileUploads, WithPagination;

    protected static ?string $slug = 'scm/pengadaan';

    protected static ?string $navigationLabel = 'SCM';

    protected static string|UnitEnum|null $navigationGroup = 'Pengadaan';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.scm-procurement';

    protected static ?string $title = 'SCM';

    protected static ?string $requestKind = null;

    protected static string $processingNeedType = 'PROJECT';

    #[Url(as: 'bagian')]
    public string $section = 'queue';

    #[Url(as: 'vendor', except: '')]
    public string $vendorProfile = '';

    #[Url(as: 'permintaan')]
    public int $selected = 0;

    public string $tab = 'request';

    public array $purchaseOrderForm = [];

    public $signedPoFile;

    public string $search = '';

    public string $vendorSearch = '';

    public string $documentVendorFilter = '';

    public string $statusFilter = '';

    public string $kindFilter = '';

    public string $companyFilter = '';

    public string $needTypeFilter = '';

    public string $departmentFilter = '';

    public string $picFilter = '';

    public string $dateFrom = '';

    public string $dateUntil = '';

    public int $version = 0;

    public bool $editing = false;

    public array $draft = [];

    #[Locked]
    public int $requestNumberId = 0;

    #[Locked]
    public string $requestNumber = '';

    public array $vendor = [];

    public bool $vendorEditorOpen = false;

    public int $vendorId = 0;

    public int $vendorVersion = 0;

    #[Locked]
    public string $vendorPortalUrl = '';

    public array $portalInvitation = ['company' => 'KPMOG', 'is_construction' => false, 'amount' => '', 'duration_months' => ''];

    public array $document = [];

    public $documentFile;

    public $attachmentFile;

    public int $attachmentTargetId = 0;

    public array $candidate = ['vendor_id' => '', 'requested_at' => '', 'followup_status' => 'diminta'];

    public array $quotation = [];

    #[Locked]
    public int $quotationCandidateId = 0;

    public array $quotationFiles = [];

    public array $cbeForm = [];

    public array $legal = [];

    public array $requirementChange = ['document_type_id' => '', 'is_required' => true, 'reason' => ''];

    public string $alternativeDocumentReason = '';

    public bool $choosingCompany = false;

    public string $newRequestNeedType = '';

    public string $newProjectNumberingId = '';

    public array $approvalRoute = ['company' => 'APCA', 'department_id' => '', 'acknowledger_id' => '', 'cbo_id' => '', 'cbo3_id' => '', 'version' => 0];

    public array $approvalPolicy = ['company' => 'APCA', 'department_id' => '', 'need_type' => 'HO', 'request_kind' => 'ALL',
        'supervisor_id' => '', 'acknowledger_id' => '', 'crosschecker_id' => '', 'approver_id' => '',
        'use_amount_escalation' => true, 'high_approver_id' => '', 'crosscheck_mode' => 'above_limit', 'version' => 0];

    public string $approvalPolicyError = '';

    public string $approvalDocument = 'PRSR';

    public const FINANCE_APPROVAL_DOCUMENTS = [
        'payment_request' => ['payment', 'APCA', 'Payment Request APCA'],
        'reimbursement' => ['reimbursement', 'APCA', 'Form Reimbursement APCA'],
        'payment' => ['payment', 'KPMOG', 'PV / ER KPMOG'],
    ];

    public function updatedApprovalDocument(): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        abort_unless(in_array($this->approvalDocument, ['PRSR', 'CBE', 'PO', 'BUDGET'], true)
            || isset(self::FINANCE_APPROVAL_DOCUMENTS[$this->approvalDocument])
            || ($this->approvalDocument === 'travel' && static::canConfigureTravelApprovals()), 422);
        if ($this->approvalDocument === 'CBE') {
            $this->newCbeApprovalPolicy();
        } elseif ($this->approvalDocument === 'PO') {
            $this->newPoApprovalPolicy();
        } elseif ($this->approvalDocument === 'BUDGET') {
            $this->newBudgetApprovalPolicy();
        } elseif ($this->approvalDocument === 'PRSR') {
            $this->newApprovalPolicy();
        }
    }

    public array $cbeApprovalPolicy = ['company' => 'KPMOG', 'acknowledger_id' => '', 'crosschecker_id' => '', 'approver_id' => '', 'version' => 0];

    public array $poApprovalPolicy = ['company' => 'KPMOG', 'buyer_id' => '', 'buyer_position' => '', 'second_buyer_id' => '', 'second_buyer_position' => '', 'version' => 0];

    public array $budgetApprovalPolicy = ['company' => 'KPMOG', 'need_type' => 'HO', 'finance_manager_id' => '', 'cbo_id' => '', 'coo_id' => '', 'version' => 0];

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
        $this->approvalDocument = 'PO';
        $this->poApprovalPolicy = PoApprovals::defaults();
        $this->resetValidation();
    }

    public function editPoApprovalPolicy(int $id): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalDocument = 'PO';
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

    public function requestCbeApproval(): void
    {
        $this->assertProcessingContext();
        $this->refreshed(app(CbeApprovals::class)->startExisting(auth()->user(), $this->selected, $this->version), 'cbe');
    }

    public function signCbe(): void
    {
        $this->assertProcessingContext();
        $request = Procurement::with('cbe')->findOrFail($this->selected);
        abort_unless(Access::manages(auth()->user(), $request), 403);
        abort_unless($request->cbe, 404);
        app(CbeApprovals::class)->sign(auth()->user(), $request->cbe->id, $this->version);
        $this->refreshed($request->fresh(), 'cbe');
        $this->dispatch('refresh-sidebar');
    }

    public function saveCbeApprovalPolicy(): void
    {
        app(CbeApprovals::class)->savePolicy(auth()->user(), $this->cbeApprovalPolicy);
        $this->newCbeApprovalPolicy();
        $this->success('Aturan CBE pada Master Approval tersimpan. CBE yang sudah diajukan tetap memakai penugasan sebelumnya.');
    }

    public array $master = ['id' => '', 'kind' => 'category', 'code' => '', 'name' => '', 'description' => '', 'has_expiry' => false, 'is_active' => true, 'category_id' => '', 'document_type_id' => '', 'is_required' => true];

    public static function canAccess(): bool
    {
        return static::canAccessProcurement() || static::canConfigureTravelApprovals();
    }

    private static function canAccessProcurement(): bool
    {
        return static::$requestKind !== null
            ? Access::has(auth()->user(), 'scm.request')
            : Access::canProcessNeedType(auth()->user(), static::$processingNeedType) || Access::has(auth()->user(), 'scm.configure');
    }

    private static function canConfigureTravelApprovals(): bool
    {
        return static::class === self::class && TravelAccess::has(auth()->user(), 'travel.configure');
    }

    public static function travelApprovalUrl(): string
    {
        return self::getUrl(['bagian' => 'settings', 'dokumen' => 'travel']);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return true;
    }

    public static function masterVendorPage(User $user): ?string
    {
        if (Access::canProcessNeedType($user, self::$processingNeedType)) {
            return self::class;
        }

        return Access::canProcessNeedType($user, 'HO') ? PurchasingOfficer::class : null;
    }

    public function mount(): void
    {
        $configure = Access::has(auth()->user(), 'scm.configure');
        $configureTravel = static::canConfigureTravelApprovals();
        if (static::$requestKind !== null) {
            $this->section = 'mine';
        } elseif (! Access::canProcessNeedType(auth()->user(), static::$processingNeedType) && ($configure || $configureTravel)) {
            $this->section = 'settings';
        }
        $document = request()->query('dokumen');
        $document = $document === 'expense_report' ? 'payment' : $document;
        if ($this->section === 'settings') {
            if ($configureTravel && (! $configure || $document === 'travel')) {
                $this->approvalDocument = 'travel';
            } elseif ($configure && is_string($document) && isset(self::FINANCE_APPROVAL_DOCUMENTS[$document])) {
                $this->approvalDocument = $document;
            }
        }
        if (! static::canAccessProcurement()) {
            return;
        }
        if ($this->selected) {
            $this->open($this->selected);
        }
        $vendorProfile = filter_var($this->vendorProfile, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $this->resetVendorForm();
        if ($this->section === 'vendors' && $vendorProfile !== false) {
            $this->editVendor($vendorProfile);
        }
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccessProcurement(), 403);
    }

    public function switchSection(string $section): void
    {
        abort_unless(in_array($section, ['mine', 'queue', 'vendors', 'settings']), 404);
        abort_if(static::$requestKind !== null ? $section !== 'mine' : $section === 'mine', 403);
        abort_if(in_array($section, ['queue', 'vendors']) && ! Access::canProcessNeedType(auth()->user(), static::$processingNeedType), 403);
        if ($section === 'settings' && ! Access::has(auth()->user(), 'scm.configure')) {
            abort_unless(static::canConfigureTravelApprovals(), 403);
            $this->approvalDocument = 'travel';
        }
        $this->section = $section;
        $this->selected = 0;
        $this->editing = false;
        $this->choosingCompany = false;
        $this->reset('quotation', 'quotationCandidateId', 'quotationFiles');
        $this->resetPage();
        $this->resetValidation();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'statusFilter', 'kindFilter', 'companyFilter', 'needTypeFilter', 'departmentFilter', 'picFilter', 'dateFrom', 'dateUntil', 'documentMonth');
        $this->resetValidation('documentMonth');
        $this->resetPage();
    }

    public function exportExcel(): BinaryFileResponse
    {
        abort_unless(static::$requestKind !== null && static::canAccess(), 403);
        $type = strtolower(static::$requestKind);
        abort_unless($this->canExportDocumentList($type), 403);

        return $this->downloadDocumentList($this->filteredRequests($this->visibleRequests(auth()->user()))->latest('id'), $type);
    }

    public function open(int $id): void
    {
        $record = Procurement::with(['items', 'cbe', 'purchaseOrder', 'legalCase.items'])->findOrFail($id);
        abort_unless(static::$requestKind !== null
            ? Access::authors(auth()->user(), $record) && $record->kind === static::$requestKind
            : $record->need_type === static::$processingNeedType && Access::manages(auth()->user(), $record), 403);
        if (static::$requestKind === null && $record->status === 'selected' && $record->cbe?->status === 'final') {
            $record = app(Workflow::class)->completeLegalFromMaster(auth()->user(), $record->id);
        }
        $this->selected = $id;
        $this->choosingCompany = false;
        $this->version = $record->version;
        $this->requestNumber = $record->number;
        $this->attachmentTargetId = 0;
        $this->editing = false;
        $this->tab = 'request';
        $allowed = static::$requestKind === null && Access::manages(auth()->user(), $record);
        $this->purchaseOrderForm = $allowed && $record->cbe ? app(PurchaseOrders::class)->defaults($record) : [];
        $terms = $record->cbe?->commercial_terms ?? [];
        if ($allowed && $record->cbe?->status !== 'final') {
            $quotes = Quotation::with('candidate')->whereHas('candidate', fn ($query) => $query->where('request_id', $record->id))->get();
            $defaults = VendorIdentity::nonPkpDefaults($quotes->pluck('candidate.vendor_id')->all());
            foreach ($quotes as $quote) {
                $terms[$quote->id] = ['non_pkp' => $defaults[$quote->candidate->vendor_id] ?? false, ...($terms[$quote->id] ?? [])];
            }
        }
        $this->cbeForm = $allowed ? ['date' => $record->cbe?->date?->format('Y-m-d') ?? now()->toDateString(), 'quotation_ids' => $record->cbe?->quotation_ids ?? [],
            'selected_vendor_id' => $record->cbe?->selected_vendor_id ?? '', 'selection_reason' => $record->cbe?->selection_reason ?? '',
            'comment' => $record->cbe?->documentComment() ?? $record->notes ?? '',
            'commercial_terms' => $terms] : [];
        $this->legal = $allowed ? ($record->legalCase?->items->mapWithKeys(fn ($i) => [$i->id => ['status' => $i->status, 'vendor_document_id' => $i->vendor_document_id ?? '', 'correction_notes' => $i->correction_notes ?? '']])->all() ?? []) : [];
        $this->alternativeDocumentReason = '';
        $this->reset('quotation', 'quotationCandidateId', 'quotationFiles', 'signedPoFile');
        $this->attachmentFile = null;
        $this->resetValidation();
    }

    public function refreshProgress(): void
    {
        if (static::$requestKind === null || $this->section !== 'mine' || ! $this->selected || $this->editing || $this->attachmentFile) {
            return;
        }

        $record = Access::scopeMine(Procurement::query(), auth()->user())->where('kind', static::$requestKind)->findOrFail($this->selected);
        if ($record->version !== $this->version) {
            $this->open($record->id);
        }
    }

    public function showTab(string $tab): void
    {
        abort_unless(in_array($tab, ['request', 'quotes', 'cbe', 'po', 'legal', 'history']), 404);
        $request = Procurement::findOrFail($this->selected);
        $this->assertSelectedKind();
        abort_unless(static::$requestKind !== null ? Access::authors(auth()->user(), $request) : Access::manages(auth()->user(), $request), 403);
        abort_if($tab !== 'request' && (static::$requestKind !== null || ! Access::manages(auth()->user(), $request)), 403);
        if (static::$requestKind === null && in_array($tab, ['po', 'legal'], true)) {
            if ($request->status === 'selected' && $request->cbe && app(PurchaseOrders::class)->approved($request->cbe)
                && VendorDocument::where('vendor_id', $request->cbe->selected_vendor_id)->exists()) {
                $request = $this->processingWorkflow()->startLegal(auth()->user(), $request->id, $this->version);
            } elseif ($request->status === 'legal') {
                $request = $this->processingWorkflow()->reuseVendorDocuments(auth()->user(), $request->id, $this->version);
            }
            $this->version = $request->version;
        }
        if ($this->tab !== $tab) {
            $this->attachmentFile = null;
        }
        $this->tab = $tab;
        $this->attachmentTargetId = $tab === 'cbe' ? ($request->cbe?->id ?? 0) : 0;
        $this->resetValidation();
    }

    public function chooseCompany(): void
    {
        abort_unless(static::$requestKind !== null && Access::has(auth()->user(), 'scm.request'), 403);
        $this->selected = 0;
        $this->editing = false;
        $this->choosingCompany = true;
        $this->newRequestNeedType = '';
        $this->newProjectNumberingId = '';
        $this->resetValidation();
    }

    public function newDraft(string $company = 'APCA'): void
    {
        abort_unless(static::$requestKind !== null && Access::has(auth()->user(), 'scm.request'), 403);
        $needType = $this->newRequestNeedType ?: 'HO';
        abort_unless(array_key_exists($needType, ApprovalPolicies::NEED_TYPES), 422);
        $number = app(RequestNumbering::class)->reserve(auth()->user(), static::$requestKind, $company, $needType,
            $needType === 'PROJECT' && $this->newProjectNumberingId !== '' ? (int) $this->newProjectNumberingId : null);
        $this->requestNumberId = $number->id;
        $this->requestNumber = $number->number;
        $this->selected = 0;
        $this->editing = true;
        $this->choosingCompany = false;
        $this->draft = ['kind' => static::$requestKind, 'company' => $company, 'need_type' => $needType, 'date' => today()->toDateString(), 'department_id' => auth()->user()->employee?->department_id ?? '',
            'requester_id' => auth()->id(),
            'project_numbering_id' => $number->project_numbering_id,
            'work_project_id' => '', 'instruction_to_vendor' => '', 'procedure_required' => '',
            'customer_po' => '', 'job_order' => '', 'delivery_point' => '', 'title' => '', 'reason' => '', 'needed_at' => '', 'notes' => '', 'requires_cbo3' => false, 'budget_currency' => 'IDR', 'budget_estimate' => '', 'finance_budget_line_id' => '', 'items' => []];
        $this->syncBudgetLineSelection();
        $this->addItem();
        $this->resetValidation();
    }

    public function editDraft(): void
    {
        $record = Procurement::with('items')->findOrFail($this->selected);
        abort_unless(static::$requestKind !== null && $record->kind === static::$requestKind && Access::authors(auth()->user(), $record) && $record->status === 'draft', 403);
        $this->draft = $record->only(['kind', 'company', 'need_type', 'project_numbering_id', 'requester_id', 'department_id', 'title', 'reason', 'notes', 'customer_po', 'job_order', 'delivery_point', 'work_project_id', 'instruction_to_vendor', 'procedure_required']);
        $this->requestNumber = $record->number;
        $this->draft['date'] = $record->date->format('Y-m-d');
        $this->draft['needed_at'] = $record->needed_at?->format('Y-m-d') ?? '';
        $this->draft['estimated_total'] = $record->estimated_total_minor ? Decimal::input($record->estimated_total_minor) : '';
        $this->draft['budget_currency'] = $record->budget_currency ?? 'IDR';
        $this->draft['budget_estimate'] = $record->budget_estimate_minor !== null ? Decimal::input($record->budget_estimate_minor) : '';
        $this->draft['finance_budget_line_id'] = (string) ($record->finance_budget_line_id ?? '');
        $this->draft['requires_cbo3'] = app(Approvals::class)->requiresCbo3($record);
        $this->draft['items'] = $record->items->map(fn ($i) => [...$i->only(['inventory_item_id', 'name', 'brand', 'item_reference', 'size', 'model_part_number', 'specification', 'unit', 'notes']),
            'materials_needed' => $i->materials_needed ?? ($record->need_type === 'PROJECT' && $record->kind === 'SR' ? $i->name : ''),
            'quantity' => Decimal::input($i->quantity_milli, 3)])->all();
        $this->syncBudgetLineSelection();
        $this->version = $record->version;
        $this->editing = true;
        $this->choosingCompany = false;
    }

    public function updatedDraftCompany(): void
    {
        $this->syncBudgetLineSelection();
    }

    public function updatedDraftDate(): void
    {
        $this->syncBudgetLineSelection();
    }

    public function updatedDraftDepartmentId(): void
    {
        $this->syncBudgetLineSelection();
    }

    public function updatedDraftNeedType(): void
    {
        $this->syncBudgetLineSelection();
    }

    public function updatedDraftProjectNumberingId(): void
    {
        $this->syncBudgetLineSelection();
    }

    private function syncBudgetLineSelection(): void
    {
        if (static::$requestKind === null || ! Schema::hasTable('finance_budget_lines')
            || ! Schema::hasColumn('scm_requests', 'finance_budget_line_id')) {
            return;
        }

        $departmentId = (int) ($this->draft['department_id'] ?? 0);
        if (! $departmentId) {
            $this->draft['finance_budget_line_id'] = '';

            return;
        }

        $lines = app(BudgetLedger::class)->linesForContext(
            $this->draft['company'] ?? 'APCA', $this->draft['date'] ?? today()->toDateString(),
            $departmentId, $this->draft['need_type'] ?? 'HO',
            filled($this->draft['project_numbering_id'] ?? null) ? (int) $this->draft['project_numbering_id'] : null,
        );
        $selectedId = (int) ($this->draft['finance_budget_line_id'] ?? 0);
        if ($lines->contains('id', $selectedId)) {
            return;
        }

        $this->draft['finance_budget_line_id'] = $lines->count() === 1 ? (string) $lines->sole()->id : '';
    }

    public function addItem(): void
    {
        $this->draft['items'][] = ['brand' => '', 'item_reference' => '', 'size' => '', 'model_part_number' => '', 'name' => '', 'specification' => '', 'materials_needed' => '', 'quantity' => '1', 'unit' => '', 'notes' => ''];
    }

    public function removeItem(int $index): void
    {
        unset($this->draft['items'][$index]);
        $this->draft['items'] = array_values($this->draft['items']);
    }

    private function workflow(): Workflow
    {
        $this->assertSelectedKind();

        return app(Workflow::class);
    }

    private function assertSelectedKind(): void
    {
        if ($this->selected) {
            $query = Procurement::whereKey($this->selected);
            static::$requestKind !== null ? $query->where('kind', static::$requestKind) : $query->where('need_type', static::$processingNeedType);
            abort_unless($query->exists(), 403);
        }
    }

    private function assertProcessingContext(): void
    {
        abort_unless(static::$requestKind === null && Access::canProcessNeedType(auth()->user(), static::$processingNeedType), 403);
        $this->assertSelectedKind();
    }

    private function processingWorkflow(): Workflow
    {
        $this->assertProcessingContext();

        return $this->workflow();
    }

    private function success(string $message = 'Perubahan tersimpan.'): void
    {
        Notification::make()->title(__($message))->success()->send();
    }

    private function refreshed(Procurement $request, string $tab): void
    {
        $this->open($request->id);
        $this->showTab($tab);
        $this->success();
    }

    public function saveDraft(): void
    {
        abort_unless(static::$requestKind !== null && ($this->draft['kind'] ?? null) === static::$requestKind, 403);
        abort_if($this->selected && ! Procurement::whereKey($this->selected)->where('kind', static::$requestKind)->exists(), 403);
        $request = $this->workflow()->saveDraft(auth()->user(), $this->draft, $this->selected ?: null, $this->version, $this->requestNumberId ?: null);
        $this->refreshed($request, 'request');
    }

    public function submitRequest(): void
    {
        abort_unless(static::$requestKind !== null, 403);
        abort_unless(Procurement::whereKey($this->selected)->where('kind', static::$requestKind)->exists(), 403);
        $this->refreshed($this->workflow()->submit(auth()->user(), $this->selected, $this->version), 'request');
    }

    public function signPrepared(): void
    {
        abort_unless(static::$requestKind !== null && Access::has(auth()->user(), 'scm.request'), 403);
        abort_if($this->selected && ! Procurement::whereKey($this->selected)->where('kind', static::$requestKind)->exists(), 403);
        $request = DB::transaction(function (): Procurement {
            if ($this->editing) {
                abort_unless(($this->draft['kind'] ?? null) === static::$requestKind, 403);
                $request = $this->workflow()->saveDraft(auth()->user(), $this->draft, $this->selected ?: null, $this->version, $this->requestNumberId ?: null);
            } else {
                $request = Procurement::findOrFail($this->selected);
            }

            return app(Signatures::class)->sign(auth()->user(), $request->id, $this->editing ? $request->version : $this->version);
        }, 3);
        $this->open($request->id);
        $this->success(__('Requested by sudah ditandatangani. Permintaan dapat diajukan untuk persetujuan :type.', [
            'type' => $request->need_type === 'PROJECT' ? 'Project' : 'HO',
        ]));
    }

    public function receiveRequest(): void
    {
        $this->refreshed($this->processingWorkflow()->receive(auth()->user(), $this->selected, $this->version), 'quotes');
    }

    public function addCandidate(): void
    {
        $this->refreshed($this->processingWorkflow()->addCandidate(auth()->user(), $this->selected, $this->version, $this->candidate), 'quotes');
    }

    public function prepareQuotation(int $candidateId): void
    {
        $this->assertProcessingContext();
        $request = Procurement::with('items')->findOrFail($this->selected);
        abort_unless(Access::manages(auth()->user(), $request), 403);
        $candidate = $request->candidates()->findOrFail($candidateId);
        $quote = $candidate->quotations()->with('lines')->first();
        $this->quotationCandidateId = $candidate->id;
        $this->quotationFiles = [];
        $this->quotation = ['number' => $quote?->number ?? '', 'date' => today()->toDateString(), 'valid_until' => '',
            'currency' => $quote?->currency ?? 'IDR', 'lead_time' => $quote?->lead_time ?? '', 'payment_terms' => $quote?->payment_terms ?? '',
            'notes' => '', 'extra' => Decimal::input($quote?->extra_minor ?? 0), 'lines' => $request->items->map(function ($item) use ($quote) {
                $line = $quote?->lines->firstWhere('request_item_id', $item->id);

                return ['request_item_id' => $item->id, 'description' => $line?->description ?? $item->specification, 'quantity' => Decimal::quantityInput($line?->quantity_milli ?? $item->quantity_milli),
                    'unit' => $line?->unit ?? $item->unit, 'price' => $line ? Decimal::input($line->price_minor) : '', 'discount' => Decimal::input($line?->discount_minor ?? 0), 'tax' => Decimal::input($line?->tax_minor ?? 0)];
            })->all()];
        $this->resetValidation();
        $this->dispatch('scm-focus', id: 'scm-quotation-number');
    }

    public function saveQuotation(): void
    {
        $workflow = $this->processingWorkflow();
        abort_unless($this->quotationCandidateId > 0, 403);
        $fileField = 'quotationFiles.'.$this->quotationCandidateId;
        $data = $this->validate([$fileField => 'nullable|file'], [], [$fileField => 'dokumen penawaran vendor']);
        $file = $data['quotationFiles'][$this->quotationCandidateId] ?? null;
        $quotation = [...$this->quotation, 'candidate_id' => $this->quotationCandidateId];
        $this->refreshed($workflow->saveQuotation(auth()->user(), $this->selected, $this->version, $quotation, $file), 'quotes');
    }

    public function cancelQuotation(): void
    {
        $this->reset('quotation', 'quotationCandidateId', 'quotationFiles');
        $this->resetValidation();
    }

    public function saveCbe(): void
    {
        $this->refreshed($this->processingWorkflow()->saveCbe(auth()->user(), $this->selected, $this->version, $this->cbeForm), 'cbe');
    }

    public function useCbeRecommendation(): void
    {
        $this->assertProcessingContext();
        $request = Procurement::with(['items', 'cbe'])->findOrFail($this->selected);
        abort_unless(Access::manages(auth()->user(), $request), 403);
        abort_unless(in_array($request->status, ['sourcing', 'quotations', 'evaluation']) && $request->cbe?->status !== 'final', 403);
        if ($request->version !== $this->version) {
            throw ValidationException::withMessages(['scm' => 'Data CBE berubah. Buka ulang sebelum memakai rekomendasi.']);
        }
        $ids = $this->cbeForm['quotation_ids'] ?? [];
        $quotes = Quotation::with(['candidate.vendor', 'lines'])->whereHas('candidate', fn ($query) => $query->where('request_id', $request->id))->whereIn('id', $ids)->get();
        abort_unless($quotes->count() === count($ids), 403);
        $comparison = CbeRecommendation::compare($quotes->map(fn ($quote) => [...$quote->toArray(), 'vendor' => $quote->candidate->vendor->toArray()])->all(),
            $request->items->toArray(), $this->cbeForm['commercial_terms'] ?? [], $request->cbe?->vat_percent ?? (int) config('scm.cbe_vat_percent'));
        $recommendation = $comparison['recommendation'];
        if ($recommendation['status'] !== 'available' || count($recommendation['vendors']) !== 1) {
            throw ValidationException::withMessages(['scm' => $recommendation['message'] ?? 'Beberapa vendor memiliki harga terendah yang sama. Pilih vendor melalui RECOMMENDED VENDOR.']);
        }
        $this->cbeForm['selected_vendor_id'] = $recommendation['vendors'][0]['id'];
        $this->dispatch('scm-focus', id: 'scm-cbeForm-selected_vendor_id');
    }

    public function finalizeCbe(): void
    {
        $this->refreshed($this->processingWorkflow()->saveCbe(auth()->user(), $this->selected, $this->version, $this->cbeForm, true), 'cbe');
    }

    public function startLegal(): void
    {
        $this->refreshed($this->processingWorkflow()->startLegal(auth()->user(), $this->selected, $this->version), 'legal');
    }

    public function savePurchaseOrder(): void
    {
        abort_unless(static::$requestKind === null, 403);
        $this->assertSelectedKind();
        $record = app(PurchaseOrders::class)->save(auth()->user(), $this->selected, $this->version, $this->purchaseOrderForm);
        $this->refreshed($record, 'po');
    }

    public function uploadSignedPurchaseOrder(): void
    {
        abort_unless(static::$requestKind === null, 403);
        $this->assertSelectedKind();
        $this->validate(['signedPoFile' => 'required|file|mimes:pdf,jpg,jpeg,png|mimetypes:application/pdf,image/jpeg,image/png|max:10240'], [
            'required' => 'Pilih file scan PO bertanda tangan basah.',
            'mimes' => 'Scan PO harus berupa file PDF, JPG, atau PNG.',
            'mimetypes' => 'Format file scan PO harus PDF, JPG, atau PNG.',
            'max' => 'Ukuran file scan PO maksimal 10 MB.',
        ]);
        $record = app(PurchaseOrders::class)->uploadSigned(auth()->user(), $this->selected, $this->version, $this->signedPoFile);
        $this->signedPoFile = null;
        $this->refreshed($record, 'po');
    }

    public function updateLegal(int $itemId): void
    {
        $this->refreshed($this->processingWorkflow()->updateLegal(auth()->user(), $this->selected, $this->version, $itemId, $this->legal[$itemId] ?? []), 'legal');
    }

    public function useAlternativeDocuments(): void
    {
        $this->refreshed($this->processingWorkflow()->useAlternativeDocuments(auth()->user(), $this->selected, $this->version, $this->alternativeDocumentReason), 'legal');
    }

    public function changeRequirement(): void
    {
        $data = $this->requirementChange;
        $this->refreshed($this->processingWorkflow()->changeRequirement(auth()->user(), $this->selected, $this->version, (int) $data['document_type_id'], (bool) $data['is_required'], $data['reason']), 'legal');
    }

    public function completeRequest(): void
    {
        $this->refreshed($this->processingWorkflow()->complete(auth()->user(), $this->selected, $this->version), 'legal');
    }

    public function uploadAttachment(): void
    {
        abort_unless(in_array($this->tab, ['request', 'cbe'], true), 403);
        if ($this->tab === 'cbe') {
            $this->assertProcessingContext();
        }
        $this->validate(['attachmentFile' => 'required|file|max:'.config('scm.upload_max_kb')], ['required' => 'Pilih file lampiran.', 'file' => 'Lampiran harus berupa file.', 'max' => 'Ukuran lampiran melebihi batas SCM.']);
        $request = $this->workflow()->attach(auth()->user(), $this->selected, $this->version, $this->tab, $this->attachmentTargetId, $this->attachmentFile);
        $this->attachmentFile = null;
        $this->refreshed($request, $this->tab);
    }

    public function newVendor(): void
    {
        $this->assertProcessingContext();
        $this->resetVendorForm();
        $this->vendorEditorOpen = true;
        $this->dispatch('scm-focus', id: 'scm-vendor-name');
    }

    private function resetVendorForm(): void
    {
        $this->vendorEditorOpen = false;
        $this->vendorProfile = '';
        $this->vendorPortalUrl = '';
        $this->vendorId = 0;
        $this->vendorVersion = 0;
        $this->vendor = array_fill_keys(['code', 'name', 'business_category', 'address', 'phone', 'email', 'pic_name', 'pic_position', 'pic_phone', 'pic_email', 'bank_name', 'bank_account_number', 'bank_account_name', 'notes'], '');
        $this->vendor['provider_type'] = 'keduanya';
        $this->vendor['is_active'] = true;
        $this->portalInvitation = ['company' => 'KPMOG', 'is_construction' => false, 'amount' => '', 'duration_months' => ''];
        $this->document = ['vendor_id' => '', 'document_type_id' => '', 'number' => '', 'title' => '', 'issued_at' => '', 'expires_at' => '', 'notes' => ''];
        $this->documentFile = null;
        $this->documentVendorFilter = '';
        $this->resetPage('documentPage');
        $this->resetValidation();
    }

    public function closeVendorEditor(): void
    {
        $this->assertProcessingContext();
        $this->resetVendorForm();
        $this->dispatch('scm-focus', id: 'scm-vendorSearch');
    }

    public function editVendor(int $id): void
    {
        $this->assertProcessingContext();
        $this->resetVendorForm();
        $vendor = Vendor::whereNull('archived_at')->findOrFail($id);
        $this->vendorEditorOpen = true;
        $this->vendorProfile = (string) $id;
        $this->vendorId = $id;
        $this->vendorVersion = $vendor->version;
        $this->vendor = $vendor->only(array_keys($this->vendor));
        $this->document['vendor_id'] = $id;
        $this->documentVendorFilter = (string) $id;
        $this->dispatch('scm-focus', id: 'scm-vendor-profile-heading');
    }

    public function saveVendor(): void
    {
        $vendor = $this->processingWorkflow()->saveVendor(auth()->user(), $this->vendor, $this->vendorId ?: null, $this->vendorVersion);
        $this->editVendor($vendor->id);
        $this->success('Profil vendor tersimpan.');
    }

    public function deleteVendor(int $id, int $version): void
    {
        $this->assertProcessingContext();
        $this->resetErrorBag('scm');
        app(VendorDeletion::class)->delete(auth()->user(), $id, $version);
        if ($this->vendorId === $id) {
            $this->resetVendorForm();
            $this->document['vendor_id'] = '';
            $this->documentVendorFilter = '';
        }
        $this->success('Vendor dihapus dari daftar master. Riwayatnya tetap tersimpan.');
    }

    public function inviteVendor(): void
    {
        $this->assertProcessingContext();
        [$registration, $url] = app(VendorEnrollment::class)->invite(auth()->user(), $this->vendorId, $this->portalInvitation);
        $this->vendorPortalUrl = $url;
        $this->success('Tautan Form 005 dibuat. Kirim tautan ini kepada vendor melalui saluran Anda.');
    }

    public function saveDocument(): void
    {
        $this->assertProcessingContext();
        $this->validate(['documentFile' => 'required|file|max:'.config('scm.upload_max_kb')], ['required' => 'Pilih file dokumen.', 'file' => 'Dokumen harus berupa file.', 'max' => 'Ukuran dokumen melebihi batas SCM.']);
        $this->workflow()->saveDocument(auth()->user(), $this->document, $this->documentFile);
        $this->documentFile = null;
        $this->success('Versi dokumen baru tersimpan.');
    }

    public function editMaster(string $kind, int $id): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $record = match ($kind) {
            'category' => Category::findOrFail($id), 'type' => DocumentType::findOrFail($id), 'requirement' => Requirement::findOrFail($id), default => abort(404)
        };
        $this->newMaster($kind);
        $this->master = array_replace($this->master, $record->getAttributes(), ['kind' => $kind]);
        $this->dispatch('scm-focus', id: 'scm-master-kind');
    }

    public function newMaster(string $kind = 'category'): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        abort_unless(in_array($kind, ['category', 'type', 'requirement']), 404);
        $this->master = ['id' => '', 'kind' => $kind, 'code' => '', 'name' => '', 'description' => '', 'has_expiry' => false, 'is_active' => true, 'category_id' => '', 'document_type_id' => '', 'is_required' => true];
        $this->resetValidation();
    }

    public function saveMaster(): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $kind = $this->master['kind'];
        $id = (int) ($this->master['id'] ?? 0);
        DB::transaction(function () use ($kind, $id): void {
            if ($kind === 'requirement') {
                $data = Validator::make($this->master, ['category_id' => 'required|integer|exists:scm_categories,id', 'document_type_id' => 'required|integer|exists:scm_document_types,id', 'is_required' => 'required|boolean'])->validate();
                $entity = Requirement::updateOrCreate(collect($data)->except('is_required')->all(), ['is_required' => $data['is_required']]);
            } elseif (in_array($kind, ['category', 'type'])) {
                $class = $kind === 'category' ? Category::class : DocumentType::class;
                $rules = ['name' => ['required', 'string', 'max:255', $kind === 'category' ? Rule::unique('scm_categories')->ignore($id) : 'string'], 'is_active' => 'required|boolean'];
                if ($kind === 'type') {
                    $rules += ['code' => ['required', 'string', 'max:100', Rule::unique('scm_document_types')->ignore($id)], 'description' => 'nullable|string|max:3000', 'has_expiry' => 'required|boolean'];
                }
                $data = Validator::make($this->master, $rules)->validate();
                $entity = $id ? $class::query()->lockForUpdate()->findOrFail($id) : new $class;
                $entity->fill($data);
                $entity->save();
            } else {
                abort(404);
            }
            $this->workflow()->audit(auth()->user(), $entity, 'pengaturan_master', $data);
        });
        $this->newMaster($kind);
        $this->success('Pengaturan tersimpan. Checklist historis tetap memakai snapshot.');
    }

    public function updatedMaster($value, string $key): void
    {
        if ($key === 'kind') {
            $this->newMaster($value);
        }
    }

    public function editApprovalRoute(int $id): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalRoute = ApprovalRoute::findOrFail($id)->only(array_keys($this->approvalRoute));
        $this->resetValidation();
    }

    public function newApprovalRoute(): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalRoute = ['company' => 'APCA', 'department_id' => '', 'acknowledger_id' => '', 'cbo_id' => '', 'cbo3_id' => '', 'version' => 0];
        $this->resetValidation();
    }

    public function saveApprovalRoute(): void
    {
        app(Approvals::class)->saveRoute(auth()->user(), $this->approvalRoute);
        $this->newApprovalRoute();
        $this->success('Penandatangan HO tersimpan. Pengajuan yang sedang berjalan tetap memakai penugasan sebelumnya.');
    }

    public function newApprovalPolicy(): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalDocument = 'PRSR';
        $this->approvalPolicy = ApprovalPolicies::defaults();
        $this->approvalPolicyError = '';
        $this->resetValidation();
    }

    public function editApprovalPolicy(int $id): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $this->approvalDocument = 'PRSR';
        $this->approvalPolicy = ApprovalPolicy::findOrFail($id)->only(array_keys(ApprovalPolicies::defaults()));
        $this->approvalPolicyError = '';
        $this->resetValidation();
        $this->dispatch('scm-focus', id: 'scm-approvalPolicy-supervisor_id');
    }

    public function saveApprovalPolicy(): void
    {
        try {
            app(ApprovalPolicies::class)->save(auth()->user(), $this->approvalPolicy);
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
        $this->editApprovalPolicy($id);
        $this->approvalPolicy['version'] = 0;
    }

    public function updated(string $property): void
    {
        if (preg_match('/^draft\.items\.(\d+)\.inventory_item_id$/', $property, $match) && static::$requestKind === 'PR') {
            $index = (int) $match[1];
            if ($id = $this->draft['items'][$index]['inventory_item_id'] ?? null) {
                $item = InventoryItem::where('is_active', true)->findOrFail($id);
                $this->draft['items'][$index] = [...$this->draft['items'][$index], 'name' => $item->name, 'brand' => $item->brand ?? '',
                    'item_reference' => $item->code, 'size' => $item->size ?? '', 'model_part_number' => $item->model ?? '',
                    'specification' => $item->specification ?: $item->name, 'unit' => $item->unit];
            }
        }
        if ($property === 'draft.requester_id') {
            abort_unless(Access::canChooseRequester(auth()->user(), static::$requestKind ?? ''), 403);
            $requester = $this->requesterCandidates()->get((int) $this->draft['requester_id']);
            $departmentIds = auth()->user()->accessibleDepartmentIds();
            $primary = $requester?->employee?->department_id;
            $this->draft['department_id'] = in_array((int) $primary, $departmentIds, true) ? $primary : '';
            $this->draft['work_project_id'] = '';
            $this->resetValidation();
        }
        if ($property === 'approvalPolicy.need_type') {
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
        if (in_array($property, ['search', 'statusFilter', 'kindFilter', 'companyFilter', 'needTypeFilter', 'departmentFilter', 'picFilter', 'dateFrom', 'dateUntil'], true)) {
            $this->resetPage();
        }
        if ($property === 'vendorSearch') {
            $this->resetPage('vendorPage');
        }
        if ($property === 'documentVendorFilter') {
            $this->resetPage('documentPage');
        }
    }

    private function visibleRequests(User $user): Builder
    {
        return static::$requestKind !== null
            ? Access::scopeMine(Procurement::query(), $user)->where('kind', static::$requestKind)
            : Access::scopeProcessing(Procurement::query(), $user, static::$processingNeedType)->whereNotIn('status', ['draft', 'approval']);
    }

    private function filteredRequests(Builder $query): Builder
    {
        $query->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$this->search.'%')->orWhere('title', 'like', '%'.$this->search.'%')))
            ->when($this->statusFilter, fn ($q) => $q->where('status', $this->statusFilter))->when($this->kindFilter, fn ($q) => $q->where('kind', $this->kindFilter))
            ->when($this->companyFilter, fn ($q) => $q->where('company', $this->companyFilter))
            ->when($this->needTypeFilter, fn ($q) => $q->where('need_type', $this->needTypeFilter))
            ->when($this->departmentFilter, fn ($q) => $q->where('department_id', $this->departmentFilter))->when($this->picFilter, fn ($q) => $q->where('scm_pic_id', $this->picFilter))
            ->when($this->dateFrom, fn ($q) => $q->whereDate('date', '>=', $this->dateFrom))->when($this->dateUntil, fn ($q) => $q->whereDate('date', '<=', $this->dateUntil));

        return static::$requestKind !== null ? $this->filterDocumentMonth($query, 'date') : $query;
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $user = auth()->user();
        $isSuperuser = $user->isSystemAdministrator();
        $isScm = static::$requestKind === null && Access::canProcessNeedType($user, static::$processingNeedType);
        $configure = static::$requestKind === null && Access::has($user, 'scm.configure');
        $configureTravel = static::canConfigureTravelApprovals();
        abort_unless(in_array($this->section, ['mine', 'queue', 'vendors', 'settings'], true), 404);
        abort_if(static::$requestKind !== null ? $this->section !== 'mine' : $this->section === 'mine', 403);
        abort_if(in_array($this->section, ['queue', 'vendors']) && ! $isScm, 403);
        if ($this->section === 'settings' && ! $configure) {
            abort_unless($configureTravel, 403);

            return ['requestKind' => null, ...compact('isSuperuser', 'isScm', 'configure', 'configureTravel')];
        }
        $canChooseRequester = Access::canChooseRequester($user, static::$requestKind ?? '');
        $requesterCandidates = $this->editing && $canChooseRequester ? $this->requesterCandidates() : collect();
        $draftRequester = $user;
        if ($this->editing) {
            $requesterId = (int) ($this->draft['requester_id'] ?? $user->id);
            abort_unless($requesterId === (int) $user->id || $canChooseRequester, 403);
            if ($canChooseRequester) {
                $draftRequester = $requesterCandidates->get($requesterId);
            }
        }
        $requestDepartmentIds = $user->accessibleDepartmentIds();
        $visible = $this->visibleRequests($user);
        $query = $this->filteredRequests(clone $visible);
        $summaryQuery = static::$requestKind !== null && $this->documentMonth !== '' ? $query : $visible;
        $summary = (clone $summaryQuery)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $missingDocuments = $isScm ? LegalItem::whereIn('legal_case_id', LegalCase::whereNull('completed_at')->whereIn('request_id', (clone $visible)->select('id'))->select('id'))
            ->where('is_required', true)->where(fn ($q) => $q->where('status', '!=', 'diterima')->orWhereNull('vendor_document_id')
            ->orWhereHas('document', fn ($d) => $d->whereDate('expires_at', '<', today())))->count() : null;
        $record = $this->selected ? (clone $visible)->with(['items', 'requester', 'numberReservation.requester', 'department', 'project', 'attachments', 'approvals.user', 'sourceAtkRequest'])->findOrFail($this->selected) : null;
        $canEditDraft = static::$requestKind !== null && $record?->status === 'draft' && Access::authors($user, $record);
        $requesterId = (int) ($this->editing ? ($this->draft['requester_id'] ?? $user->id) : $record?->requester_id);
        $canSignPrepared = static::$requestKind !== null && ($this->editing || $record?->status === 'draft')
            && Access::canSignRequestedBy($user, static::$requestKind, $requesterId);
        $canSubmitRequest = ! $this->editing && $canEditDraft && ($canSignPrepared || $record->hasPreparedSignature());
        $waitingForRequestedSignature = static::$requestKind === 'SR' && $canChooseRequester && ! $canSignPrepared
            && ($this->editing ? $draftRequester !== null : ($canEditDraft && ! $record->hasPreparedSignature()));
        $canManage = $isScm && $record && Access::manages($user, $record);
        if ($record && ! $canManage) {
            $this->tab = 'request';
            $this->cbeForm = [];
            $this->legal = [];
            $this->reset('quotation', 'quotationCandidateId', 'quotationFiles');
        }
        if ($canManage) {
            $record->load(['candidates.vendor', 'candidates.quotations.lines', 'candidates.quotations.attachments', 'cbe', 'purchaseOrder.signedBy', 'legalCase.items.document.attachments', 'audits.actor']);
        }
        $finalCbe = $record?->cbe()->where('status', 'final')->first();
        $selectedQuote = $finalCbe ? collect($finalCbe->snapshot['quotes'])->firstWhere('vendor.id', $finalCbe->selected_vendor_id) : null;
        $selectedQuotation = $selectedQuote ? Quotation::with('attachments')->whereHas('candidate', fn ($q) => $q->where('request_id', $record->id)->where('vendor_id', $finalCbe->selected_vendor_id))->find($selectedQuote['id']) : null;
        $quotes = $canManage ? $record->candidates->flatMap(fn ($c) => $c->quotations) : collect();
        $vendors = $isScm ? Vendor::whereNull('archived_at')->orderBy('name')->get() : collect();
        $candidateCompanies = $canManage ? $record->candidates->map(fn ($candidate) => VendorIdentity::companyKey($candidate->vendor->name)) : collect();
        $candidateVendors = $canManage ? $vendors->filter(fn (Vendor $vendor) => $vendor->is_active
            && $vendor->supportsRequestKind($record->kind) && ! $candidateCompanies->contains(VendorIdentity::companyKey($vendor->name))) : collect();
        $documents = $isScm ? VendorDocument::with(['documentType', 'attachments'])->when($record?->legalCase, fn ($q) => $q->where('vendor_id', $record->legalCase->vendor_id))->orderByDesc('id')->get() : collect();
        $duplicate = $isScm && filled($this->vendor['name'] ?? '') ? Vendor::where('id', '!=', $this->vendorId)->where(fn ($q) => $q->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($this->vendor['name']))])->when(filled($this->vendor['email'] ?? ''), fn ($q) => $q->orWhere('email', $this->vendor['email'])))->pluck('name') : collect();
        $statuses = array_map('__', Workflow::REQUEST_STATUS_LABELS);
        $processorLabel = ($record?->need_type ?? static::$processingNeedType) === 'HO' ? 'Purchasing Officer' : 'SCM';
        if (static::$requestKind === null) {
            $statuses['sourcing'] = __('Diterima :team', ['team' => __($processorLabel)]);
        }
        $statusOptions = static::$requestKind !== null ? $statuses : array_diff_key($statuses, ['draft' => true, 'approval' => true]);
        $recordStatus = $record ? match ($record->status) {
            'submitted' => __('Menunggu penerimaan :team', ['team' => __($processorLabel)]),
            'sourcing' => __('Diterima :team', ['team' => __($processorLabel)]),
            default => $statuses[$record->status],
        } : null;
        $approvalTarget = null;
        if ($this->editing && static::$requestKind !== null && $draftRequester && ($isSuperuser || $draftRequester->canAccessDepartment((int) ($this->draft['department_id'] ?? 0)))) {
            $approvalTarget = app(Approvals::class)->route($this->draft['company'] ?? 'APCA', (int) $this->draft['department_id'])?->cbo3?->name;
        }

        $routingPlan = null;
        $routingIssue = null;
        if ($this->editing && static::$requestKind !== null && $draftRequester && ($isSuperuser || $draftRequester->canAccessDepartment((int) ($this->draft['department_id'] ?? 0)))) {
            try {
                $routingPlan = app(Approvals::class)->submissionPlan($draftRequester, $this->draft['company'] ?? 'APCA', (int) $this->draft['department_id'],
                    (bool) ($this->draft['requires_cbo3'] ?? false), $this->draft['need_type'] ?? 'HO', static::$requestKind);
            } catch (ValidationException $exception) {
                $routingIssue = collect($exception->errors())->flatten()->first();
            }
        }
        $budgetLineOptions = collect();
        $budgetLine = null;
        $budgetUsage = null;
        if (static::$requestKind !== null && Schema::hasTable('finance_budget_lines')
            && Schema::hasColumn('scm_requests', 'finance_budget_line_id')) {
            $budgetLedger = app(BudgetLedger::class);
            if ($this->editing && filled($this->draft['department_id'] ?? null)) {
                $budgetLineOptions = $budgetLedger->linesForContext(
                    $this->draft['company'] ?? 'APCA', $this->draft['date'] ?? today()->toDateString(),
                    (int) $this->draft['department_id'], $this->draft['need_type'] ?? 'HO',
                    filled($this->draft['project_numbering_id'] ?? null) ? (int) $this->draft['project_numbering_id'] : null,
                );
                $budgetLine = $budgetLineOptions->firstWhere('id', (int) ($this->draft['finance_budget_line_id'] ?? 0));
            } elseif ($record?->finance_budget_line_id) {
                $record->loadMissing('financeBudgetLine.scope.budget', 'financeBudgetLine.scope.project', 'financeBudgetLine.account');
                $budgetLine = $record->financeBudgetLine;
            }
            if ($budgetLine) {
                $budgetUsage = $budgetLedger->lineSummary($budgetLine);
            }
        }
        $submissionPlan = null;
        $submissionIssue = null;
        if ($canEditDraft && ! $this->editing) {
            try {
                $submissionPlan = app(Approvals::class)->submissionPlan($record->requester, $record->company, $record->department_id, app(Approvals::class)->requiresCbo3($record), $record->need_type ?? 'HO', $record->kind);
            } catch (ValidationException $exception) {
                $submissionIssue = collect($exception->errors())->flatten()->first();
            }
        }

        return ['requestKind' => static::$requestKind, 'processorLabel' => $processorLabel, 'recordStatus' => $recordStatus, 'isScm' => $isScm, 'configure' => $configure, 'configureTravel' => $configureTravel, 'canRequest' => static::$requestKind !== null && Access::has($user, 'scm.request'), 'canManage' => $canManage,
            'canChooseRequester' => $canChooseRequester, 'canEditDraft' => $canEditDraft, 'canSignPrepared' => $canSignPrepared,
            'canSubmitRequest' => $canSubmitRequest, 'waitingForRequestedSignature' => $waitingForRequestedSignature,
            'isSuperuser' => $isSuperuser,
            'preparedSignatureLabel' => $canSignPrepared && $requesterId !== (int) $user->id
                ? __('Tanda tangani sebagai :name', ['name' => $user->name])
                : __('Tanda tangani'),
            'draftRequesterName' => $draftRequester?->name ?? '',
            'inventoryItemOptions' => $this->editing && static::$requestKind === 'PR' && InventoryCatalogue::installed() ? InventoryItem::where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($item) => [$item->id => $item->code.' / '.$item->name.' / '.$item->unit])->all() : [],
            'requesterOptions' => $requesterCandidates->mapWithKeys(fn ($account) => [$account->id => $account->name])->all(),
            'projectNumberingOptions' => static::$requestKind !== null ? ProjectNumbering::where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($master) => [$master->id => $master->code.' - '.$master->name])->all() : [],
            'cbeApprovalPolicies' => $configure ? CbeApprovalPolicy::with(['acknowledger', 'crosschecker', 'approver'])->orderBy('company')->get() : collect(),
            'poApprovalAvailable' => $configure && Schema::hasTable('scm_po_approval_policies') && Schema::hasColumn('scm_po_approval_policies', 'second_buyer_id'),
            'poApprovalPolicies' => $configure && Schema::hasTable('scm_po_approval_policies') && Schema::hasColumn('scm_po_approval_policies', 'second_buyer_id') ? PoApprovalPolicy::with(['buyer', 'secondBuyer'])->orderBy('company')->get() : collect(),
            'budgetApprovalAvailable' => $configure && Schema::hasTable('finance_budget_approval_policies'),
            'budgetApprovalPolicies' => $configure && Schema::hasTable('finance_budget_approval_policies') ? FinanceBudgetApprovalPolicy::with(['financeManager', 'cbo', 'coo'])->orderBy('company')->orderBy('need_type')->get() : collect(),
            'poPolicyUsers' => $configure ? User::with('employee')->orderBy('name')->get()->filter(fn ($account) => $account->isActiveForAccess())->pluck('name', 'id')->all() : [],
            'submissionPlan' => $submissionPlan, 'submissionIssue' => $submissionIssue,
            'routingPlan' => $routingPlan, 'routingIssue' => $routingIssue,
            'budgetLineOptions' => $budgetLineOptions->mapWithKeys(function ($line): array {
                $available = app(BudgetLedger::class)->lineSummary($line)['available_minor'];

                return [$line->id => __('Sisa :amount', [
                    'amount' => ($available < 0 ? '-' : '').Decimal::money(abs($available), $line->scope->budget->currency),
                ])];
            })->all(),
            'budgetLine' => $budgetLine, 'budgetUsage' => $budgetUsage,
            'approvalPolicies' => $configure ? ApprovalPolicy::with(['department', 'supervisor', 'acknowledger', 'crosschecker', 'approver', 'highApprover'])->orderBy('need_type')->orderBy('company')->orderBy('department_id')->get() : collect(),
            'policyUsers' => $configure ? User::with(['employee', 'roles'])->orderBy('name')->get()
                ->filter(fn ($account) => $account->isActiveForAccess() && (($this->approvalPolicy['need_type'] ?? 'HO') !== 'PROJECT' || ! app(ApprovalPolicies::class)->isCbo($account)))
                ->mapWithKeys(fn ($account) => [$account->id => $account->name.(filled($account->employee?->position) ? ' ('.$account->employee->position.')' : '')])->all() : [],
            'records' => $query->with('department')->latest('id')->paginate(15), 'record' => $record, 'summary' => $summary, 'statuses' => $statuses, 'statusOptions' => $statusOptions, 'approvalTarget' => $approvalTarget,
            'canExportDocuments' => static::$requestKind !== null && $this->canExportDocumentList(strtolower(static::$requestKind)),
            'vendors' => $vendors, 'candidateVendors' => $candidateVendors,
            'vendorRegistrations' => $isScm && $this->vendorId ? VendorRegistration::where('vendor_id', $this->vendorId)->latest('id')->get() : collect(),
            'pendingRegistrations' => $isScm && $this->section === 'vendors' ? VendorRegistration::with('vendor')->where('status', 'submitted')->whereNull('revoked_at')->orderBy('submitted_at')->paginate(5, ['*'], 'registrationPage') : null,
            'vendorRows' => $isScm ? Vendor::whereNull('archived_at')->when($this->vendorSearch, fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$this->vendorSearch.'%')->orWhere('code', 'like', '%'.$this->vendorSearch.'%')))->orderBy('name')->paginate(15, ['*'], 'vendorPage') : null,
            'documents' => $documents, 'quotes' => $quotes, 'duplicateVendors' => $duplicate,
            'documentRows' => $isScm ? VendorDocument::with(['vendor', 'documentType', 'attachments'])->when($this->documentVendorFilter, fn ($q) => $q->where('vendor_id', $this->documentVendorFilter))->orderByDesc('id')->paginate(15, ['*'], 'documentPage') : null,
            'missingDocuments' => $missingDocuments,
            'approvalRoutes' => $configure ? ApprovalRoute::with(['department', 'acknowledger', 'cbo', 'cbo3'])->orderBy('company')->orderBy('department_id')->get() : collect(),
            'approvalUsers' => $configure ? User::with('employee')->orderBy('name')->get()->filter(fn ($account) => $account->isActiveForAccess())->pluck('name', 'id') : collect(),
            'types' => ($isScm || $configure) ? DocumentType::orderBy('name')->get() : collect(), 'categories' => Category::orderBy('name')->get(),
            'requirements' => $configure ? Requirement::with('documentType')->get() : collect(), 'departments' => Department::whereIn('id', $requestDepartmentIds)->pluck('name', 'id'),
            'pics' => $isScm ? (clone $visible)->whereNotNull('scm_pic_id')->join('users', 'users.id', '=', 'scm_requests.scm_pic_id')->distinct()->pluck('users.name', 'users.id') : collect(),
            'finalCbe' => $finalCbe, 'selectedQuote' => $selectedQuote, 'selectedQuotation' => $selectedQuotation,
            'finalCbeAttachments' => $finalCbe ? Attachment::where('cbe_id', $finalCbe->id)->get() : collect(),
            'cbeAttachments' => $canManage && $record->cbe ? Attachment::where('cbe_id', $record->cbe->id)->get() : collect()];
    }

    private function requesterCandidates(): Collection
    {
        abort_unless(Access::canChooseRequester(auth()->user(), static::$requestKind ?? ''), 403);

        return User::with('employee.department')->orderBy('name')->get()->keyBy('id');
    }
}
