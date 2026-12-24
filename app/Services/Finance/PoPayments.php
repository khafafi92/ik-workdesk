<?php

namespace App\Services\Finance;

use App\Models\FinanceBudgetLine;
use App\Models\FinancePoPayment;
use App\Models\FinancePoPaymentFile;
use App\Models\Scm\PurchaseOrder;
use App\Models\Scm\Vendor;
use App\Models\User;
use App\Services\Scm\Access;
use App\Services\Scm\Decimal;
use App\Services\Scm\PurchaseOrders;
use App\Services\Scm\ServiceReceipts;
use App\Services\Scm\Validation;
use App\Services\Scm\Workflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PoPayments
{
    public const KINDS = ['dp' => 'An advance / DP', 'progress' => 'Installment', 'settlement' => 'Pelunasan'];

    public const TIMINGS = ['before_delivery' => 'Before delivery', 'after_receipt' => 'After item reception (PR)', 'other' => 'As agreed'];

    public static function serviceTiming(string $kind): string
    {
        return $kind === 'dp' ? 'before_delivery' : 'other';
    }

    private function requiredProgress(PurchaseOrder $order, array $data): ?int
    {
        $value = $data['required_progress'] ?? null;
        if ($order->request->kind !== 'SR') {
            $this->reject(filled($value), __('Work progress applies only to service orders.'));

            return null;
        }
        $this->reject($data['timing'] === 'after_receipt', __('Only purchase requests (PR) can use the goods receipt payment condition.'));
        $this->reject($data['timing'] !== self::serviceTiming($data['kind']), __('Select the payment condition for this service installment.'));
        if ($data['kind'] === 'dp') {
            $this->reject(filled($value), __('An advance does not require work progress.'));

            return null;
        }
        if ($data['kind'] === 'settlement') {
            $this->reject(filled($value) && Decimal::parse($value) !== 10000, __('Final payment requires 100% documented completion.'));

            return 10000;
        }
        $threshold = filled($value) ? Decimal::parse($value) : 0;
        $this->reject($threshold <= 0 || $threshold > 10000, __('Enter a percentage above 0 and up to 100, with at most two decimal places.'));

        return $threshold;
    }

    public function orders(User $user): Builder
    {
        abort_unless(Access::has($user, 'finance.payments'), 403);

        return PurchaseOrder::query()->whereHas('request', fn (Builder $query) => $query
            ->when(! $user->isSystemAdministrator(), fn (Builder $scope) => $scope->whereIn('department_id', $user->accessibleDepartmentIds())));
    }

    public function order(User $user, int $id): PurchaseOrder
    {
        return $this->orders($user)->with(['request', 'cbe.selectedVendor', 'signedBy'])->findOrFail($id);
    }

    public function plan(User $actor, int $orderId, array $input, ?UploadedFile $invoice): FinancePoPayment
    {
        $data = Validation::make($input, ['token' => 'required|uuid', 'kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'description' => 'required|string|max:255', 'timing' => ['required', Rule::in(array_keys(self::TIMINGS))],
            'required_progress' => 'nullable', 'payment_percent' => 'nullable',
            'due_on' => 'nullable|date', 'amount' => 'required', 'invoice_number' => 'nullable|string|max:255', 'notes' => 'nullable|string|max:2000'])->validate();
        $amount = Decimal::parse($data['amount']);
        $this->reject($amount <= 0, 'The terminal nomin must be more than zero.');
        if ($invoice) {
            $this->validateFile($invoice);
        }
        $paths = [];
        try {
            return DB::transaction(function () use ($actor, $orderId, $data, $amount, $invoice, &$paths): FinancePoPayment {
                $order = $this->orders($actor)->lockForUpdate()->findOrFail($orderId);
                $order->load(['request', 'cbe']);
                $this->reject($order->status === 'cancelled', 'You cannot add an installment to a cancelled PO.');
                $threshold = $this->requiredProgress($order, $data);
                $existing = FinancePoPayment::where('token', $data['token'])->first();
                if ($existing) {
                    $existingInvoice = $existing->files()->where('type', 'invoice')->first();
                    $same = (int) $existing->purchase_order_id === (int) $order->id && (int) $existing->created_by === (int) $actor->id
                        && $existing->kind === $data['kind'] && $existing->description === $data['description']
                        && $existing->timing === $data['timing'] && $existing->amount_minor === $amount
                        && $existing->required_progress_bps === $threshold
                        && $existing->due_on?->toDateString() === ($data['due_on'] ?? null)
                        && $existing->invoice_number === ($data['invoice_number'] ?? null) && $existing->notes === ($data['notes'] ?? null)
                        && (bool) $existingInvoice === (bool) $invoice;
                    if ($same && $invoice && $existingInvoice) {
                        $disk = Storage::disk('scm');
                        $savedHash = $disk->exists($existingInvoice->path) ? hash_file('sha256', $disk->path($existingInvoice->path)) : false;
                        $uploadHash = hash_file('sha256', $invoice->getRealPath());
                        $same = $disk->exists($existingInvoice->path)
                            && $existingInvoice->original_name === $this->originalName($invoice)
                            && is_string($savedHash) && is_string($uploadHash) && hash_equals($savedHash, $uploadHash);
                    }
                    $this->reject(! $same, 'This installment request already exists. Reload the page and review the payments.');

                    return $existing;
                }
                $this->reject(! $order->cbe || ! app(PurchaseOrders::class)->approved($order->cbe)
                    || ! app(PurchaseOrders::class)->legalComplete($order->request, $order->cbe), 'Complete the CBE and vendor documentation before recording an installment payment.');
                $this->reject(! $order->isSigned(), 'Unggah scan PO bertanda tangan basah di modul Pengadaan sebelum menjadwalkan pembayaran.');
                $snapshot = $order->snapshot;
                $total = $snapshot['evaluation']['total_minor'] ?? null;
                $currency = $snapshot['currency'] ?? null;
                $this->reject(! is_int($total) || $total <= 0 || ! is_string($currency), 'PO value is incomplete. Check PO before recording payment.');
                if (filled($data['payment_percent'] ?? null)) {
                    $share = Decimal::parse($data['payment_percent']);
                    $this->reject($share <= 0 || $share > 10000 || Decimal::percentageOf($total, $share) !== $amount,
                        __('The installment amount must match its percentage of the PO total.'));
                }
                $planned = (int) $order->payments()->whereIn('status', ['planned', 'paid'])->sum('amount_minor');
                $this->reject($amount > $total - $planned, 'The installments cannot exceed the PO total.');
                $payment = $order->payments()->create(['token' => $data['token'], 'kind' => $data['kind'], 'description' => $data['description'], 'timing' => $data['timing'],
                    'required_progress_bps' => $threshold,
                    'due_on' => $data['due_on'] ?? null, 'amount_minor' => $amount, 'currency' => $currency, 'invoice_number' => $data['invoice_number'] ?? null,
                    'notes' => $data['notes'] ?? null, 'status' => 'planned', 'created_by' => $actor->id]);
                if ($invoice) {
                    $this->store($actor, $payment, 'invoice', $invoice, $paths);
                }
                $this->audit($actor, $payment, 'rencana_pembayaran_po', ['order_id' => $order->id, 'amount_minor' => $amount,
                    'required_progress_bps' => $threshold,
                    'currency' => $currency, 'kind' => $data['kind'], 'timing' => $data['timing'], 'due_on' => $data['due_on'] ?? null]);

                return $payment;
            });
        } catch (\Throwable $exception) {
            foreach ($paths as $path) {
                Storage::disk('scm')->delete($path);
            }
            throw $exception;
        }
    }

    public function recordPaid(User $actor, int $paymentId, array $input, UploadedFile $proof, ?UploadedFile $invoice, ?array $expectedBank = null): FinancePoPayment
    {
        $data = Validation::make($input, ['paid_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'payment_reference' => 'required|string|max:255',
            'invoice_number' => 'nullable|string|max:255'])->validate();
        $this->validateFile($proof);
        if ($invoice) {
            $this->validateFile($invoice);
        }
        $paths = [];
        try {
            return DB::transaction(function () use ($actor, $paymentId, $data, $proof, $invoice, $expectedBank, &$paths): FinancePoPayment {
                $payment = FinancePoPayment::findOrFail($paymentId);
                $order = $this->orders($actor)->lockForUpdate()->findOrFail($payment->purchase_order_id);
                $payment = FinancePoPayment::where('purchase_order_id', $order->id)->lockForUpdate()->findOrFail($paymentId);
                $this->reject($order->status === 'cancelled', 'PO has been canceled and can\'t be processed.');
                $this->reject(! $order->isSigned(), 'Unggah scan PO bertanda tangan basah di modul Pengadaan sebelum mencatat pembayaran.');
                $this->reject($payment->status !== 'planned', 'Termins are paid or canceled. Reload the data.');
                $order->load(['cbe', 'request']);
                $vendor = $order->cbe?->selected_vendor_id
                    ? Vendor::whereKey($order->cbe->selected_vendor_id)->lockForUpdate()->first()
                    : null;
                $bank = $vendor ? $vendor->only(['bank_name', 'bank_account_number', 'bank_account_name']) : null;
                $this->reject($expectedBank !== null && $expectedBank !== ($bank ?? []), 'The vendor bank details changed. Reopen the installment and verify the account before saving.');
                $report = null;
                if ($order->request->kind === 'SR') {
                    $this->reject($payment->timing === 'after_receipt',
                        __('Cancel this old installment and create a new one with the agreed service progress requirement.'));
                    $threshold = $payment->serviceProgressRequirement();
                    if ($threshold !== null) {
                        $report = app(ServiceReceipts::class)->paymentReport($order, $threshold, $data['paid_on']);
                        $this->reject(! $report || ! Storage::disk('scm')->exists($report->evidence_path),
                            __('A report showing at least :progress% completion is required on or before the payment date.', [
                                'progress' => Decimal::percentInput($threshold),
                            ]));
                    }
                } elseif ($payment->timing === 'after_receipt') {
                    $this->reject(! $order->receipts()->whereDate('received_on', '<=', $data['paid_on'])->exists(),
                        __('This PO needs a goods receipt dated on or before the payment date.'));
                }
                $this->reject($invoice && $payment->files()->where('type', 'invoice')->exists(), 'An invoice already exists for this installment.');
                if ($invoice) {
                    $this->store($actor, $payment, 'invoice', $invoice, $paths);
                }
                $this->store($actor, $payment, 'proof', $proof, $paths);
                $payment->update(['status' => 'paid', 'paid_on' => $data['paid_on'], 'payment_reference' => $data['payment_reference'],
                    'invoice_number' => $data['invoice_number'] ?? $payment->invoice_number, 'paid_by' => $actor->id,
                    'service_receipt_id' => $report?->id, 'vendor_bank_snapshot' => $bank]);
                $this->audit($actor, $payment, 'catat_pembayaran_po', ['order_id' => $order->id, 'amount_minor' => $payment->amount_minor,
                    'service_receipt_id' => $report?->id, 'progress_bps' => $report?->progress_bps,
                    'currency' => $payment->currency, 'paid_on' => $data['paid_on'], 'payment_reference' => $data['payment_reference']]);

                return $payment->fresh();
            });
        } catch (\Throwable $exception) {
            foreach ($paths as $path) {
                Storage::disk('scm')->delete($path);
            }
            throw $exception;
        }
    }

    public function checkInvoice(User $actor, int $orderId, int $paymentId, int $version, array $input): FinancePoPayment
    {
        return DB::transaction(function () use ($actor, $orderId, $paymentId, $version, $input) {
            $order = $this->orders($actor)->with(['request', 'cbe'])->lockForUpdate()->findOrFail($orderId);
            $payment = $order->payments()->lockForUpdate()->findOrFail($paymentId);
            $matching = app(InvoiceMatching::class);
            $this->reject(! $matching->applies($order, $payment), __('Only receipt-based goods installments can be checked.'));
            $invoice = $payment->files()->where('type', 'invoice')->first();
            $this->reject(! $invoice || ! Storage::disk('scm')->exists($invoice->path), __('Attach the invoice before checking its lines.'));
            $this->reject(($payment->invoice_check['version'] ?? 0) !== $version, __('The invoice check changed. Reopen it to see the latest figures.'));
            $lines = $matching->parseLines($order, $input);
            $result = $matching->compare($order, $payment, $order->payments()->get(), $order->receipts()->with('movements')->get(), $lines);
            $check = [
                'version' => $version + 1, 'file_id' => $invoice->id, 'invoice_number' => $payment->invoice_number,
                'checked_by' => $actor->id, 'name' => $actor->name, 'checked_at' => now()->toIso8601String(),
                'input' => $lines, 'result' => $result,
            ];
            $payment->update(['invoice_check' => $check]);
            $this->audit($actor, $payment, 'pencocokan_invoice_po', $check);

            return $payment;
        }, 3);
    }

    public function attachInvoice(User $actor, int $paymentId, string $number, UploadedFile $file): void
    {
        Validation::make(['number' => $number], ['number' => 'required|string|max:255'])->validate();
        $this->validateFile($file);
        $paths = [];
        try {
            DB::transaction(function () use ($actor, $paymentId, $number, $file, &$paths): void {
                $candidate = FinancePoPayment::findOrFail($paymentId);
                $order = $this->orders($actor)->lockForUpdate()->findOrFail($candidate->purchase_order_id);
                $payment = FinancePoPayment::where('purchase_order_id', $order->id)->lockForUpdate()->findOrFail($paymentId);
                $this->reject($order->status === 'cancelled', 'Invoice cannot be added to canceled PO.');
                $this->reject($payment->status === 'cancelled' || $payment->files()->where('type', 'invoice')->exists(), 'You cannot add an invoice to this installment.');
                $this->store($actor, $payment, 'invoice', $file, $paths);
                $payment->update(['invoice_number' => $number]);
                $this->audit($actor, $payment, 'lampirkan_invoice_po', ['order_id' => $order->id, 'invoice_number' => $number]);
            });
        } catch (\Throwable $exception) {
            foreach ($paths as $path) {
                Storage::disk('scm')->delete($path);
            }
            throw $exception;
        }
    }

    public function cancel(User $actor, int $paymentId, string $reason): void
    {
        Validation::make(['reason' => $reason], ['reason' => 'required|string|min:10|max:2000'])->validate();
        DB::transaction(function () use ($actor, $paymentId, $reason): void {
            $candidate = FinancePoPayment::findOrFail($paymentId);
            $order = $this->orders($actor)->lockForUpdate()->findOrFail($candidate->purchase_order_id);
            $payment = FinancePoPayment::where('purchase_order_id', $order->id)->lockForUpdate()->findOrFail($paymentId);
            $this->reject($order->status === 'cancelled', 'PO\'s been canceled.');
            $this->reject($payment->status !== 'planned', 'Only an unpaid term can be canceled.');
            $payment->update(['status' => 'cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => now()]);
            $this->audit($actor, $payment, 'batal_termin_po', ['order_id' => $order->id], $reason);
        }, 3);
    }

    public function cancelOrder(User $actor, int $orderId, string $reason): PurchaseOrder
    {
        Validation::make(['reason' => $reason], ['reason' => 'required|string|min:10|max:2000'])->validate();

        return DB::transaction(function () use ($actor, $orderId, $reason): PurchaseOrder {
            $order = $this->orders($actor)->with('request')->lockForUpdate()->findOrFail($orderId);
            $this->reject($order->status === 'cancelled', 'PO\'s been canceled.');
            $this->reject($order->payments()->where('status', 'paid')->exists(), 'You cannot cancel a paid PO.');
            $this->reject($order->receipts()->exists(), 'The PO cannot be canceled after the receipts are recorded.');
            $this->reject($order->request->kind === 'SR' && $order->serviceReceipts()->exists(), __('The PO cannot be canceled because service receipts are recorded.'));

            if ($order->request->finance_budget_line_id) {
                FinanceBudgetLine::lockForUpdate()->findOrFail($order->request->finance_budget_line_id);
            }

            $order->update(['status' => 'cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => now(),
                'cancellation_reason' => trim($reason)]);
            $plannedPayments = FinancePoPayment::where('purchase_order_id', $order->id)->where('status', 'planned')->lockForUpdate()->get();
            foreach ($plannedPayments as $payment) {
                $payment->update(['status' => 'cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => now()]);
                DB::table('finance_po_payment_events')->insert(['payment_id' => $payment->id, 'actor_id' => $actor->id,
                    'action' => 'batal_termin_po', 'details' => json_encode(['order_id' => $order->id], JSON_THROW_ON_ERROR),
                    'reason' => trim($reason), 'created_at' => now()]);
            }
            app(Workflow::class)->audit($actor, $order, 'batalkan_po', [
                'status' => 'cancelled', 'cancelled_at' => $order->cancelled_at,
                'cancelled_payment_ids' => $plannedPayments->pluck('id')->all(),
            ], $order->request_id, trim($reason));

            return $order->fresh();
        }, 3);
    }

    private function validateFile(UploadedFile $file): void
    {
        Validation::make(['file' => $file], ['file' => 'required|file|max:'.config('scm.upload_max_kb').'|mimes:pdf,jpg,jpeg,png|mimetypes:application/pdf,image/jpeg,image/png'])->validate();
        $ext = strtolower($file->getClientOriginalExtension());
        $head = file_get_contents($file->getRealPath(), false, null, 0, 8);
        $valid = match ($ext) {
            'pdf' => $file->getMimeType() === 'application/pdf' && str_starts_with($head, '%PDF-'),
            'jpg', 'jpeg' => $file->getMimeType() === 'image/jpeg' && str_starts_with($head, "\xFF\xD8\xFF") && @getimagesize($file->getRealPath()) !== false,
            'png' => $file->getMimeType() === 'image/png' && $head === "\x89PNG\r\n\x1a\n" && @getimagesize($file->getRealPath()) !== false,
            default => false,
        };
        $this->reject(! $valid, 'File must be a valid PDF/JPG/PNG.');
    }

    private function store(User $actor, FinancePoPayment $payment, string $type, UploadedFile $file, array &$paths): void
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('finance/'.now()->format('Y/m'), Str::uuid().'.'.$ext, 'scm');
        $this->reject(! $path, 'File failed to save.');
        $paths[] = $path;
        FinancePoPaymentFile::create(['payment_id' => $payment->id, 'type' => $type, 'path' => $path,
            'original_name' => $this->originalName($file),
            'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => $actor->id]);
    }

    private function originalName(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension());

        return mb_substr(preg_replace('/[\x00-\x1F\x7F]/', '', basename(str_replace('\\', '/', $file->getClientOriginalName()))) ?: 'paperwork.'.$ext, 0, 255);
    }

    private function reject(bool $condition, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages(['finance' => $message]);
        }
    }

    private function audit(User $actor, FinancePoPayment $payment, string $action, array $details, ?string $reason = null): void
    {
        DB::table('finance_po_payment_events')->insert(['payment_id' => $payment->id, 'actor_id' => $actor->id, 'action' => $action,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'reason' => $reason, 'created_at' => now()]);
    }
}
