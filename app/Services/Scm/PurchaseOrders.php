<?php

namespace App\Services\Scm;

use App\Models\FinanceBudgetLine;
use App\Models\InventoryReceipt;
use App\Models\Scm\Cbe;
use App\Models\Scm\PoApprovalPolicy;
use App\Models\Scm\Procurement;
use App\Models\Scm\PurchaseOrder;
use App\Models\User;
use App\Services\Finance\BudgetLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseOrders
{
    public function approved(Cbe $cbe): bool
    {
        return $cbe->status === 'final'
            && $cbe->approvals()->where('role', 'approved')->where('status', 'signed')->exists()
            && app(CbeApprovals::class)->complete($cbe);
    }

    public function legalComplete(Procurement $request, Cbe $cbe): bool
    {
        $legal = $request->legalCase;

        return $request->status === 'completed' && $legal?->completed_at !== null
            && (int) $legal->cbe_id === (int) $cbe->id
            && (int) $legal->vendor_id === (int) $cbe->selected_vendor_id;
    }

    public function defaults(Procurement $request): array
    {
        $order = $request->purchaseOrder;
        if ($order) {
            return [
                'number' => $order->number,
                'issued_at' => $order->issued_at->toDateString(),
                'supplier_address' => $order->supplier_address ?? '',
                'order_contact' => $order->order_contact ?? '',
                'delivery_terms' => $order->delivery_terms,
                'delivery_time' => $order->delivery_time,
                'payment_terms' => $order->payment_terms,
                'notes' => $order->notes ?? '',
            ];
        }
        $quote = $request->cbe ? $this->selectedQuote($request->cbe) : null;

        return [
            'number' => '', 'issued_at' => today()->toDateString(),
            'supplier_address' => $quote['vendor']['address'] ?? '',
            'order_contact' => $quote['vendor']['pic_name'] ?? '',
            'delivery_terms' => $request->delivery_point ?? '',
            'delivery_time' => $quote['lead_time'] ?? '',
            'payment_terms' => $quote['payment_terms'] ?? '',
            'notes' => '',
        ];
    }

    public function save(User $actor, int $requestId, int $version, array $input): Procurement
    {
        $data = Validator::make($input, [
            'number' => 'required|string|max:190', 'issued_at' => 'required|date',
            'supplier_address' => 'nullable|string|max:3000', 'order_contact' => 'nullable|string|max:255',
            'delivery_terms' => 'required|string|max:3000', 'delivery_time' => 'required|string|max:255',
            'payment_terms' => 'required|string|max:3000', 'notes' => 'nullable|string|max:5000',
        ], [], ['number' => 'nomor PO', 'issued_at' => 'tanggal PO', 'delivery_terms' => 'tujuan pengiriman',
            'delivery_time' => 'waktu pengiriman', 'payment_terms' => 'syarat pembayaran'])->validate();
        $data['number'] = trim($data['number']);
        if ($data['number'] === '') {
            throw ValidationException::withMessages(['number' => 'Nomor PO wajib diisi.']);
        }

        try {
            return DB::transaction(function () use ($actor, $requestId, $version, $data): Procurement {
                $request = Procurement::lockForUpdate()->findOrFail($requestId);
                abort_unless(Access::manages($actor, $request), 403);
                if ($request->version !== $version) {
                    throw ValidationException::withMessages(['scm' => 'Data pengadaan berubah. Buka ulang sebelum menyimpan PO.']);
                }
                $cbe = $request->cbe()->lockForUpdate()->first();
                if (! $cbe || ! $this->approved($cbe)) {
                    throw ValidationException::withMessages(['scm' => 'PO tersedia setelah seluruh persetujuan CBE, termasuk Approved By, selesai.']);
                }
                $request->setRelation('legalCase', $request->legalCase()->lockForUpdate()->first());
                if (! $this->legalComplete($request, $cbe)) {
                    throw ValidationException::withMessages(['scm' => 'Selesaikan legalitas vendor terpilih sebelum membuat PO.']);
                }
                $order = $request->purchaseOrder()->lockForUpdate()->first();
                if ($order?->status === 'cancelled') {
                    throw ValidationException::withMessages(['scm' => 'PO yang sudah dibatalkan tidak dapat diubah.']);
                }
                if ($order?->isSigned()) {
                    throw ValidationException::withMessages(['scm' => 'PO yang sudah diunggah scan tanda tangan basahnya tidak dapat diubah.']);
                }
                if ($order && InventoryReceipt::where('purchase_order_id', $order->id)->exists()) {
                    throw ValidationException::withMessages(['scm' => 'PO tidak dapat diubah setelah penerimaan barang tercatat.']);
                }
                if ($order && $request->kind === 'SR' && $order->serviceReceipts()->exists()) {
                    throw ValidationException::withMessages(['scm' => 'PO tidak dapat diubah setelah penerimaan jasa tercatat.']);
                }
                $snapshot = $order?->snapshot ?? $this->snapshot($cbe);
                if ($request->finance_budget_line_id) {
                    $budgetLine = FinanceBudgetLine::with('scope.budget')->lockForUpdate()->findOrFail($request->finance_budget_line_id);
                    if ($budgetLine->scope->budget->currency !== ($snapshot['currency'] ?? null)) {
                        throw ValidationException::withMessages(['scm' => 'Mata uang PO harus sama dengan mata uang peruntukan anggaran.']);
                    }
                    $available = app(BudgetLedger::class)->lineSummary($budgetLine, $order?->id)['available_minor'];
                    if ((int) data_get($snapshot, 'evaluation.total_minor', 0) > $available) {
                        throw ValidationException::withMessages(['scm' => 'Nilai PO melebihi sisa anggaran pada peruntukan yang dipilih.']);
                    }
                }
                if ((! array_key_exists('buyer_signer', $snapshot) || ! array_key_exists('second_buyer_signer', $snapshot)) && Schema::hasTable('scm_po_approval_policies')) {
                    $policy = PoApprovalPolicy::with('buyer')->where('company', $request->company)->first();
                    if ($policy) {
                        $snapshot['buyer_signer'] ??= ['name' => $policy->buyer->name, 'position' => $policy->buyer_position];
                        if (Schema::hasColumn('scm_po_approval_policies', 'second_buyer_id') && $policy->secondBuyer) {
                            $snapshot['second_buyer_signer'] ??= ['name' => $policy->secondBuyer->name, 'position' => $policy->second_buyer_position];
                        }
                    }
                }
                $numberKey = mb_strtolower($data['number']);
                $duplicate = PurchaseOrder::where('company', $request->company)->where('number_key', $numberKey)
                    ->when($order, fn ($query) => $query->whereKeyNot($order->id))->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages(['number' => 'Nomor PO sudah digunakan untuk perusahaan ini.']);
                }
                $before = $order?->only(['number', 'issued_at', 'supplier_address', 'order_contact', 'delivery_terms', 'delivery_time', 'payment_terms', 'notes']);
                $order ??= new PurchaseOrder(['request_id' => $request->id, 'cbe_id' => $cbe->id,
                    'company' => $request->company, 'created_by' => $actor->id]);
                $order->fill([...$data, 'number_key' => $numberKey, 'snapshot' => $snapshot, 'updated_by' => $actor->id]);
                $order->save();
                $request->increment('version');
                app(Workflow::class)->audit($actor, $order, $before ? 'ubah_draft_po' : 'buat_draft_po',
                    ['before' => $before, 'after' => $order->only(['number', 'issued_at', 'supplier_address', 'order_contact', 'delivery_terms', 'delivery_time', 'payment_terms', 'notes'])], $request->id);

                return $request->fresh();
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['number' => 'Nomor PO atau pengadaan ini sudah memiliki PO. Muat ulang dan periksa kembali.']);
        }
    }

    private function selectedQuote(Cbe $cbe): ?array
    {
        return collect($cbe->snapshot['quotes'] ?? [])->first(fn ($quote): bool => (int) ($quote['vendor']['id'] ?? 0) === (int) $cbe->selected_vendor_id);
    }

    private function snapshot(Cbe $cbe): array
    {
        $quote = $this->selectedQuote($cbe);
        if (! $quote || $cbe->final_minor === null || empty($quote['lines']) || empty($quote['currency']) || ! isset($quote['id'], $quote['number'], $quote['vendor']['name'], $quote['extra_minor'])) {
            throw ValidationException::withMessages(['scm' => 'Snapshot penawaran vendor terpilih belum lengkap. Periksa CBE sebelum membuat PO.']);
        }
        $evaluation = $quote['evaluation'] ?? CbePricing::evaluate($quote, $cbe->commercial_terms[$quote['id']] ?? [], (int) $cbe->vat_percent);
        $lines = [];
        $subtotal = 0;
        foreach ($quote['lines'] as $line) {
            $item = collect($cbe->snapshot['items'] ?? [])->firstWhere('id', $line['request_item_id'] ?? null);
            if (! $item || ! isset($line['quantity_milli'], $line['price_minor'])) {
                throw ValidationException::withMessages(['scm' => 'Item pada snapshot CBE tidak lengkap. PO belum dapat dibuat.']);
            }
            $gross = Decimal::gross((int) $line['quantity_milli'], (int) $line['price_minor']);
            $subtotal += $gross;
            $lines[] = ['request_item_id' => (int) $item['id'], 'name' => $item['name'] ?? '', 'specification' => $item['specification'] ?? '',
                'quantity_milli' => (int) $line['quantity_milli'], 'unit' => $line['unit'],
                'price_minor' => (int) $line['price_minor'], 'gross_minor' => $gross];
        }
        if (! isset($evaluation['subtotal_minor'], $evaluation['discount_minor'], $evaluation['net_minor'], $evaluation['tax_minor'], $evaluation['total_minor'])
            || $subtotal !== (int) $evaluation['subtotal_minor']
            || $subtotal - (int) $evaluation['discount_minor'] + (int) $quote['extra_minor'] !== (int) $evaluation['net_minor']
            || (int) $evaluation['net_minor'] + (int) $evaluation['tax_minor'] !== (int) $evaluation['total_minor']
            || (int) $evaluation['total_minor'] !== (int) $cbe->final_minor) {
            throw ValidationException::withMessages(['scm' => 'Nilai PO tidak cocok dengan CBE final. Periksa snapshot sebelum membuat PO.']);
        }
        $company = $cbe->snapshot['request']['company'] ?? $cbe->request->company;

        return ['request_number' => $cbe->snapshot['request']['number'] ?? $cbe->request->number,
            'cbe_number' => $cbe->number, 'company' => $company,
            'company_name' => $company === 'KPMOG' ? 'PT KPM OIL & GAS' : config('scm.companies.'.$company.'.logo_alt', $company),
            'vendor' => $quote['vendor'], 'quotation_number' => $quote['number'], 'currency' => $quote['currency'],
            'lines' => $lines, 'extra_minor' => (int) $quote['extra_minor'], 'evaluation' => $evaluation];
    }

    public function uploadSigned(User $actor, int $requestId, int $version, UploadedFile $file): Procurement
    {
        Validator::make(['signedFile' => $file], [
            'signedFile' => 'required|file|mimes:pdf,jpg,jpeg,png|mimetypes:application/pdf,image/jpeg,image/png|max:10240',
        ], [
            'required' => 'Pilih file scan PO bertanda tangan basah.',
            'mimes' => 'Scan PO harus berupa file PDF, JPG, atau PNG.',
            'mimetypes' => 'Format file scan PO harus PDF, JPG, atau PNG.',
            'max' => 'Ukuran file scan PO maksimal 10 MB.',
        ], ['signedFile' => 'scan PO bertanda tangan'])->validate();

        $mime = (string) $file->getMimeType();
        $extension = match ($mime) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            default => 'jpg',
        };
        $directory = 'purchase-orders/'.now()->format('Y/m');
        $filename = Str::uuid().'.'.$extension;
        $storedPath = null;
        $oldPath = null;

        try {
            $updated = DB::transaction(function () use ($actor, $requestId, $version, $file, $mime, $directory, $filename, &$storedPath, &$oldPath): Procurement {
                $request = Procurement::lockForUpdate()->findOrFail($requestId);
                abort_unless(Access::manages($actor, $request), 403);
                if ($request->version !== $version) {
                    throw ValidationException::withMessages(['scm' => 'Data pengadaan berubah. Buka ulang sebelum mengunggah scan PO.']);
                }
                $order = $request->purchaseOrder()->lockForUpdate()->first();
                if (! $order) {
                    throw ValidationException::withMessages(['scm' => 'Simpan draft PO terlebih dahulu sebelum mengunggah scan PO bertanda tangan.']);
                }
                if ($order->status === 'cancelled') {
                    throw ValidationException::withMessages(['scm' => 'PO yang sudah dibatalkan tidak dapat diubah.']);
                }
                $hasReceipts = $order->receipts()->exists() || ($request->kind === 'SR' && $order->serviceReceipts()->exists());
                if (! $order->canUploadSignedScan($hasReceipts)) {
                    throw ValidationException::withMessages(['scm' => 'Scan PO bertanda tangan tidak dapat diganti setelah pembayaran atau penerimaan tercatat.']);
                }

                $storedPath = $directory.'/'.$filename;
                Storage::disk('scm')->putFileAs($directory, $file, $filename);
                $oldPath = $order->signed_path;
                $originalName = mb_substr(basename((string) $file->getClientOriginalName()), 0, 255) ?: 'po-ttd.'.$extension;

                $order->update([
                    'signed_path' => $storedPath,
                    'signed_name' => $originalName,
                    'signed_mime' => $mime,
                    'signed_size' => $file->getSize(),
                    'signed_at' => now(),
                    'signed_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
                $request->increment('version');
                app(Workflow::class)->audit($actor, $order, 'unggah_po_ttd', [
                    'number' => $order->number,
                    'signed_name' => $originalName,
                    'replaced' => filled($oldPath),
                    'after_receipt' => $hasReceipts,
                ], $request->id);

                return $request->fresh();
            }, 3);

            if ($oldPath && $oldPath !== $storedPath) {
                Storage::disk('scm')->delete($oldPath);
            }

            return $updated;
        } catch (\Throwable $exception) {
            if ($storedPath) {
                Storage::disk('scm')->delete($storedPath);
            }
            throw $exception;
        }
    }
}
