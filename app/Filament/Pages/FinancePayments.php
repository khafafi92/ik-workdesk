<?php

namespace App\Filament\Pages;

use App\Filament\LocalizedPage as Page;
use App\Models\FinancePoPayment;
use App\Models\InventoryReceipt;
use App\Services\Finance\InvoiceMatching;
use App\Services\Finance\PoPayments;
use App\Services\Finance\TransferReconciliation;
use App\Services\Scm\Access;
use App\Services\Scm\Decimal;
use Filament\Notifications\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use UnitEnum;

class FinancePayments extends Page
{
    use WithFileUploads, WithPagination;

    protected static ?string $slug = 'finance/pembayaran-po';

    protected static ?string $title = 'PO Payment';

    protected static ?string $navigationLabel = 'PO Payment';

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected string $view = 'filament.pages.finance-payments';

    #[Url(as: 'cari')]
    public string $search = '';

    #[Locked]
    public int $selectedOrder = 0;

    #[Locked]
    public int $selectedPayment = 0;

    #[Locked]
    public string $planToken = '';

    #[Locked]
    public string $suggestedAmount = '';

    #[Locked]
    public string $suggestedDescription = '';

    #[Locked]
    public array $confirmedVendorBank = [];

    #[Locked]
    public bool $serviceOrder = false;

    public array $plan = ['kind' => '', 'description' => '', 'timing' => '', 'required_progress' => '', 'payment_percent' => '',
        'due_on' => '', 'amount' => '', 'invoice_number' => '', 'notes' => ''];

    public array $paid = ['paid_on' => '', 'payment_reference' => '', 'invoice_number' => ''];

    public string $cancelReason = '';

    public string $orderCancelReason = '';

    public string $paymentAction = '';

    public $invoiceFile;

    public $proofFile;

    public $paidInvoiceFile;

    public $lateInvoiceFile;

    public string $lateInvoiceNumber = '';

    public array $invoiceLines = [];

    #[Locked]
    public int $checkVersion = 0;

    #[Locked]
    public int $checkingPayment = 0;

    #[Locked]
    public int $transferPayment = 0;

    #[Locked]
    public string $transferVersion = '';

    public string $transferAmount = '';

    public string $transferNote = '';

    public static function canAccess(): bool
    {
        return Access::has(auth()->user(), 'finance.payments');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openOrder(int $id): void
    {
        $this->reset('transferPayment', 'transferVersion', 'transferAmount', 'transferNote');
        $this->reset('invoiceLines', 'checkVersion', 'checkingPayment');
        $order = app(PoPayments::class)->order(auth()->user(), $id);
        $this->selectedOrder = $id;
        $this->serviceOrder = $order->request->kind === 'SR';
        $this->planToken = (string) Str::uuid();
        $this->selectedPayment = 0;
        $this->paymentAction = '';
        $this->reset('plan', 'paid', 'cancelReason', 'orderCancelReason', 'invoiceFile', 'proofFile', 'paidInvoiceFile', 'lateInvoiceFile', 'lateInvoiceNumber');
        $this->suggestedAmount = $this->suggestedDescription = '';
        if (! $order->payments()->whereIn('status', ['planned', 'paid'])->exists()
            && preg_match('/\bDP\s*([0-9]{1,3}(?:[.,][0-9]{1,2})?)\s*%/i', $order->payment_terms, $match)
            && preg_match_all('/[0-9]+(?:[.,][0-9]+)?\s*%/', $order->payment_terms) === 1) {
            $this->plan['kind'] = 'dp';
            if ($this->serviceOrder) {
                $this->plan['timing'] = PoPayments::serviceTiming('dp');
                $this->plan['payment_percent'] = $match[1];
            }
            $this->plan['description'] = 'DP '.$match[1].'%';
            $this->suggestedDescription = $this->plan['description'];
            $this->suggestPercentageAmount($this->plan['description']);
        }
        $this->resetValidation();
    }

    public function updatedPlanDescription(string $description): void
    {
        if ($this->serviceOrder || ($this->plan['kind'] ?? '') === 'settlement') {
            return;
        }
        if ($this->plan['amount'] !== '' && $this->plan['amount'] !== $this->suggestedAmount) {
            return;
        }
        if ($this->plan['amount'] === $this->suggestedAmount) {
            $this->plan['amount'] = $this->suggestedAmount = '';
        }
        $this->suggestPercentageAmount($description);
    }

    public function updatedPlanPaymentPercent(?string $value): void
    {
        if (! $this->serviceOrder || ! in_array($this->plan['kind'], ['dp', 'progress'], true)) {
            return;
        }
        $this->plan['amount'] = $this->suggestedAmount = '';
        if (preg_match('/^\d{1,3}(?:[.,]\d{1,2})?$/D', trim($value ?? ''))) {
            $this->suggestPercentageAmount(trim($value).'%');
        }
    }

    public function updatedPlanKind(string $kind): void
    {
        if (! $this->selectedOrder) {
            return;
        }

        if ($this->serviceOrder) {
            $this->plan['timing'] = PoPayments::serviceTiming($kind);
            $this->plan['required_progress'] = $this->plan['payment_percent'] = '';
        }
        if ($this->plan['description'] === $this->suggestedDescription) {
            $this->plan['description'] = '';
        }
        $this->suggestedDescription = '';
        if ($kind === 'settlement') {
            if (trim($this->plan['description']) === '') {
                $this->plan['description'] = $this->suggestedDescription = 'Pelunasan';
            }
            $order = app(PoPayments::class)->order(auth()->user(), $this->selectedOrder);
            $total = $order->snapshot['evaluation']['total_minor'] ?? null;
            $allocated = (int) $order->payments()->whereIn('status', ['planned', 'paid'])->sum('amount_minor');
            $remaining = is_int($total) ? max(0, $total - $allocated) : 0;
            $this->plan['amount'] = $this->suggestedAmount = $remaining > 0 ? Decimal::input($remaining) : '';
        } elseif ($this->plan['amount'] === $this->suggestedAmount) {
            $this->plan['amount'] = $this->suggestedAmount = '';
            if (! $this->serviceOrder) {
                $this->suggestPercentageAmount($this->plan['description']);
            }
        }
    }

    private function suggestPercentageAmount(string $description): void
    {
        if (! $this->selectedOrder || preg_match_all('/(?<![\d.,])([0-9]{1,3}(?:[.,][0-9]{1,2})?)\s*%/', $description, $matches) !== 1) {
            return;
        }
        $percent = Decimal::parse($matches[1][0]);
        if ($percent <= 0 || $percent > 10000) {
            return;
        }

        $order = app(PoPayments::class)->order(auth()->user(), $this->selectedOrder);
        $total = $order->snapshot['evaluation']['total_minor'] ?? null;
        if (! is_int($total) || $total <= 0) {
            return;
        }

        $amount = Decimal::percentageOf($total, $percent);
        $this->plan['amount'] = $this->suggestedAmount = Decimal::input($amount);
    }

    public function closeOrder(): void
    {
        $this->reset('transferPayment', 'transferVersion', 'transferAmount', 'transferNote');
        $this->reset('invoiceLines', 'checkVersion', 'checkingPayment');
        $this->selectedOrder = $this->selectedPayment = 0;
        $this->serviceOrder = false;
        $this->paymentAction = '';
        $this->reset('plan', 'paid', 'cancelReason', 'orderCancelReason', 'invoiceFile', 'proofFile', 'paidInvoiceFile', 'lateInvoiceFile', 'lateInvoiceNumber');
        $this->suggestedAmount = $this->suggestedDescription = '';
        $this->resetValidation();
    }

    public function savePlan(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['invoiceFile' => 'nullable|file|max:'.config('scm.upload_max_kb')]);
        app(PoPayments::class)->plan(auth()->user(), $this->selectedOrder, [...$this->plan, 'token' => $this->planToken], $this->invoiceFile);
        $this->planToken = (string) Str::uuid();
        $this->reset('plan', 'invoiceFile');
        $this->suggestedAmount = $this->suggestedDescription = '';
        $this->resetValidation();
        Notification::make()->title(__('Payment installment saved.'))->success()->send();
    }

    public function preparePaid(int $id): void
    {
        $order = app(PoPayments::class)->order(auth()->user(), $this->selectedOrder);
        $payment = FinancePoPayment::where('purchase_order_id', $this->selectedOrder)->findOrFail($id);
        abort_unless($payment->status === 'planned', 409);
        $this->confirmedVendorBank = $order->cbe?->selectedVendor?->only(['bank_name', 'bank_account_number', 'bank_account_name']) ?? [];
        $this->selectedPayment = $id;
        $this->paymentAction = 'pay';
        $this->paid = ['paid_on' => today()->toDateString(), 'payment_reference' => '', 'invoice_number' => $payment->invoice_number ?? ''];
        $this->reset('proofFile', 'paidInvoiceFile', 'cancelReason');
        $this->resetValidation();
    }

    public function prepareCheck(int $id): void
    {
        $order = app(PoPayments::class)->order(auth()->user(), $this->selectedOrder);
        $payment = $order->payments()->findOrFail($id);
        abort_unless(app(InvoiceMatching::class)->applies($order, $payment)
            && $payment->files()->where('type', 'invoice')->exists(), 409);
        $this->selectedPayment = $this->checkingPayment = $id;
        $this->paymentAction = 'check';
        $this->checkVersion = $payment->invoice_check['version'] ?? 0;
        $this->invoiceLines = [];
        foreach (array_values($order->snapshot['lines'] ?? []) as $index => $line) {
            $row = $payment->invoice_check['input'][$index] ?? null;
            $this->invoiceLines[] = [
                'quantity' => $row ? Decimal::quantityInput($row['quantity_milli']) : '',
                'price' => $row ? Decimal::input($row['price_minor']) : '',
            ];
        }
        $this->resetValidation();
    }

    public function saveCheck(): void
    {
        abort_unless($this->paymentAction === 'check' && $this->selectedPayment === $this->checkingPayment, 409);
        $payment = app(PoPayments::class)->checkInvoice(auth()->user(), $this->selectedOrder, $this->selectedPayment, $this->checkVersion, $this->invoiceLines);
        $this->checkVersion = $payment->invoice_check['version'];
        $this->resetValidation();
        if ($payment->invoice_check['result']['review']) {
            Notification::make()->title(__('Check saved. Review the flagged lines and invoice reference.'))->warning()->send();
        } else {
            Notification::make()->title(__('Invoice check saved.'))->success()->send();
        }
    }

    public function prepareInvoice(int $id): void
    {
        app(PoPayments::class)->order(auth()->user(), $this->selectedOrder);
        $payment = FinancePoPayment::where('purchase_order_id', $this->selectedOrder)->findOrFail($id);
        abort_if($payment->status === 'cancelled' || $payment->files()->where('type', 'invoice')->exists(), 409);
        $this->selectedPayment = $id;
        $this->paymentAction = 'invoice';
        $this->lateInvoiceNumber = $payment->invoice_number ?? '';
        $this->reset('lateInvoiceFile', 'proofFile', 'paidInvoiceFile', 'cancelReason');
        $this->resetValidation();
    }

    public function saveInvoice(): void
    {
        app(PoPayments::class)->order(auth()->user(), $this->selectedOrder);
        abort_unless(FinancePoPayment::where('purchase_order_id', $this->selectedOrder)->whereKey($this->selectedPayment)->exists(), 404);
        $this->validate(['lateInvoiceFile' => 'required|file|max:'.config('scm.upload_max_kb')]);
        app(PoPayments::class)->attachInvoice(auth()->user(), $this->selectedPayment, $this->lateInvoiceNumber, $this->lateInvoiceFile);
        $this->selectedPayment = 0;
        $this->paymentAction = '';
        $this->reset('lateInvoiceFile', 'lateInvoiceNumber');
        $this->resetValidation();
        Notification::make()->title(__('Invoice saved.'))->success()->send();
    }

    public function savePaid(): void
    {
        app(PoPayments::class)->order(auth()->user(), $this->selectedOrder);
        abort_unless(FinancePoPayment::where('purchase_order_id', $this->selectedOrder)->whereKey($this->selectedPayment)->exists(), 404);
        $this->validate(['proofFile' => 'required|file|max:'.config('scm.upload_max_kb'), 'paidInvoiceFile' => 'nullable|file|max:'.config('scm.upload_max_kb')]);
        app(PoPayments::class)->recordPaid(auth()->user(), $this->selectedPayment, $this->paid, $this->proofFile, $this->paidInvoiceFile, $this->confirmedVendorBank);
        $this->selectedPayment = 0;
        $this->paymentAction = '';
        $this->reset('paid', 'proofFile', 'paidInvoiceFile');
        $this->resetValidation();
        Notification::make()->title(__('Payment and evidence are stored.'))->success()->send();
    }

    public function cancelPlan(): void
    {
        app(PoPayments::class)->order(auth()->user(), $this->selectedOrder);
        abort_unless(FinancePoPayment::where('purchase_order_id', $this->selectedOrder)->whereKey($this->selectedPayment)->exists(), 404);
        app(PoPayments::class)->cancel(auth()->user(), $this->selectedPayment, $this->cancelReason);
        $this->selectedPayment = 0;
        $this->paymentAction = '';
        $this->reset('paid', 'proofFile', 'paidInvoiceFile', 'cancelReason');
        $this->resetValidation();
        Notification::make()->title(__('Installment cancelled.'))->success()->send();
    }

    public function prepareCancelOrder(): void
    {
        $order = app(PoPayments::class)->order(auth()->user(), $this->selectedOrder);
        abort_unless($order->status !== 'cancelled'
            && ! $order->payments()->where('status', 'paid')->exists()
            && ! $order->receipts()->exists()
            && ($order->request->kind !== 'SR' || ! $order->serviceReceipts()->exists()), 409);
        $this->paymentAction = 'cancel_order';
        $this->reset('orderCancelReason');
        $this->resetValidation();
    }

    public function cancelOrder(): void
    {
        app(PoPayments::class)->cancelOrder(auth()->user(), $this->selectedOrder, $this->orderCancelReason);
        $this->paymentAction = '';
        $this->reset('orderCancelReason');
        $this->resetValidation();
        Notification::make()->title(__('PO canceled and budget commitment removed.'))->success()->send();
    }

    public function prepareTransfer(int $id): void
    {
        $group = app(TransferReconciliation::class)->open(auth()->user(), $this->selectedOrder, $id);
        $this->transferPayment = $id;
        $this->transferVersion = $group['version'];
        $this->transferAmount = $group['history'] ? Decimal::input($group['history'][0]['transfer_minor']) : '';
        $this->transferNote = '';
        $this->resetValidation();
    }

    public function closeTransfer(): void
    {
        $this->reset('transferPayment', 'transferVersion', 'transferAmount', 'transferNote');
        $this->resetValidation(['transferAmount', 'transferNote', 'transfer']);
    }

    public function saveTransfer(): void
    {
        abort_unless($this->transferPayment && $this->selectedOrder, 409);
        $check = app(TransferReconciliation::class)->save(auth()->user(), $this->selectedOrder,
            $this->transferPayment, $this->transferVersion, $this->transferAmount, $this->transferNote);
        $this->closeTransfer();
        if ($check['difference_minor'] || $check['bank_differs'] || $check['files_differ']) {
            Notification::make()->title(__('Transfer review saved with differences.'))->warning()->send();
        } else {
            Notification::make()->title(__('Transfer review saved.'))->success()->send();
        }
    }

    private function paymentReferences(Collection $payments): array
    {
        $reconciliation = app(TransferReconciliation::class);
        $groups = $reconciliation->groups($payments);
        $match = null;
        $selected = $payments->firstWhere('id', $this->selectedPayment);
        $date = $this->paid['paid_on'] ?? null;
        $reference = $this->paid['payment_reference'] ?? null;
        if ($this->paymentAction === 'pay' && $selected?->status === 'planned' && is_string($date) && is_string($reference)) {
            $key = $reconciliation->key($this->selectedOrder, $selected->currency, $date, $reference);
            $match = $groups[$key] ?? null;
        }

        return [$match, array_filter($groups, fn ($group) => $group['count'] > 1)];
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $loadError = false;
        $schemaMissing = false;
        $order = null;
        $payments = collect();
        $receipts = collect();
        $invoiceChecks = [];
        $hasServiceReceipts = false;
        try {
            $schemaMissing = ! Schema::hasTable('finance_po_payments') || ! Schema::hasTable('finance_po_payment_files')
                || ! Schema::hasTable('finance_po_payment_events') || ! Schema::hasColumn('scm_purchase_orders', 'status')
                || ! Schema::hasColumn('scm_purchase_orders', 'cancelled_by') || ! Schema::hasColumn('scm_purchase_orders', 'signed_path')
                || ! Schema::hasColumn('finance_po_payments', 'vendor_bank_snapshot')
                || ! Schema::hasColumn('finance_po_payments', 'required_progress_bps')
                || ! Schema::hasColumn('finance_po_payments', 'service_receipt_id')
                || ! Schema::hasColumn('finance_po_payments', 'invoice_check')
                || ! Schema::hasColumns('scm_service_receipts', ['progress_bps', 'corrects_id', 'reused_evidence_id', 'evidence_sha256', 'correction_reason']);
            if ($schemaMissing) {
                $orders = new LengthAwarePaginator([], 0, 15);
            } else {
                $orders = app(PoPayments::class)->orders(auth()->user())->with(['request', 'cbe.selectedVendor'])
                    ->withExists(['receipts', 'serviceReceipts'])->withCount(['payments', 'payments as planned_count' => fn ($query) => $query->where('status', 'planned')])
                    ->withSum(['payments as paid_minor' => fn ($query) => $query->where('status', 'paid')], 'amount_minor')
                    ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($scope) => $scope->where('number', 'like', '%'.trim($this->search).'%')
                        ->orWhereHas('request', fn ($request) => $request->where('number', 'like', '%'.trim($this->search).'%'))))
                    ->latest('id')->paginate(15);
                if ($this->selectedOrder) {
                    $order = app(PoPayments::class)->order(auth()->user(), $this->selectedOrder);
                    $payments = $order->payments()->with(['files', 'serviceReceipt'])->orderBy('id')->get();
                    $receipts = InventoryReceipt::with('movements.balance.item')->where('purchase_order_id', $order->id)->orderByDesc('received_on')->get(['id', 'received_on', 'reference']);
                    $hasServiceReceipts = $order->request->kind === 'SR' && $order->serviceReceipts()->exists();
                    $matching = app(InvoiceMatching::class);
                    foreach ($payments as $payment) {
                        if ($matching->applies($order, $payment)) {
                            $needsDetails = $payment->invoice_check || ($this->paymentAction === 'check' && $this->selectedPayment === $payment->id);
                            $invoiceChecks[$payment->id] = $needsDetails
                                ? $matching->compare($order, $payment, $payments, $receipts, $payment->invoice_check['input'] ?? [])
                                : ['lines' => $order->snapshot['lines'] ?? []];
                        }
                    }
                }
            }
        } catch (QueryException $exception) {
            report($exception);
            $loadError = true;
            $orders = new LengthAwarePaginator([], 0, 15);
        }

        [$matchingReference, $sharedReferences] = $this->paymentReferences($payments);

        return compact('orders', 'order', 'payments', 'receipts', 'invoiceChecks', 'hasServiceReceipts', 'loadError', 'schemaMissing', 'matchingReference', 'sharedReferences');
    }
}
