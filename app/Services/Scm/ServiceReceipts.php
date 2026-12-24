<?php

namespace App\Services\Scm;

use App\Models\Scm\PurchaseOrder;
use App\Models\Scm\ServiceReceipt;
use App\Models\User;
use App\Services\Finance\PoPayments;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ServiceReceipts
{
    public function order(User $actor, int $orderId): PurchaseOrder
    {
        $order = PurchaseOrder::with('request')->findOrFail($orderId);
        abort_unless($order->request->kind === 'SR', 404);
        if (! Access::views($actor, $order->request)) {
            app(PoPayments::class)->order($actor, $orderId);
        }

        return $order;
    }

    public function canReceive(User $actor, PurchaseOrder $order): bool
    {
        return $order->request->kind === 'SR'
            && $order->request->status === 'completed'
            && $order->status !== 'cancelled'
            && Access::authors($actor, $order->request);
    }

    public function progress(PurchaseOrder $order, Collection $history): Collection
    {
        $received = $history->flatMap(fn (ServiceReceipt $receipt) => $receipt->lines)
            ->groupBy('position')->map(fn (Collection $lines): int => $lines->sum('quantity_milli'));

        return collect(array_values($order->snapshot['lines'] ?? []))
            ->mapWithKeys(function (array $line, int $index) use ($received): array {
                $position = $index + 1;
                $ordered = (int) ($line['quantity_milli'] ?? 0);
                $accepted = (int) $received->get($position, 0);

                return [$position => [
                    'name' => ($line['name'] ?? '') ?: __('Baris PO :line', ['line' => $position]),
                    'unit' => $line['unit'] ?? '',
                    'ordered' => $ordered,
                    'accepted' => $accepted,
                    'remaining' => max(0, $ordered - $accepted),
                ]];
            });
    }

    public function paymentReport(PurchaseOrder $order, int $threshold, string $paidOn): ?ServiceReceipt
    {
        $reports = $order->serviceReceipts()->doesntHave('correction')
            ->where('progress_bps', '>=', $threshold)->whereDate('received_on', '<=', $paidOn)
            ->whereNotNull('evidence_path')->orderByDesc('progress_bps')->latest('id');
        $report = $reports->first();
        if ($report?->progress_bps === 10000) {
            $date = $report->received_on->toDateString();
            $history = $order->serviceReceipts()->with('lines')->whereDate('received_on', '<=', $date)->get();
            if (! $this->completeOn($order, $history, $date)) {
                return $reports->where('progress_bps', '<', 10000)->first();
            }
        }

        return $report;
    }

    private function completeOn(PurchaseOrder $order, Collection $history, string $date, array $added = []): bool
    {
        $asOf = $history->filter(fn (ServiceReceipt $record) => $record->received_on->toDateString() <= $date);
        $lines = $this->progress($order, $asOf);

        return $lines->isNotEmpty() && $lines->every(fn ($line, $position) => $line['remaining'] <= ($added[$position] ?? 0));
    }

    public function latestReport(PurchaseOrder $order): ?ServiceReceipt
    {
        return $order->serviceReceipts()->whereNotNull('progress_bps')->latest('id')->first();
    }

    public function canCorrect(PurchaseOrder $order, ServiceReceipt $report): bool
    {
        return ! $order->payments()->where('service_receipt_id', $report->id)->exists();
    }

    private function validateReport(PurchaseOrder $order, Collection $history, array $data, int $reported, array $quantities): void
    {
        $previous = $order->serviceReceipts()->whereNotNull('progress_bps')->doesntHave('correction')->latest('id');
        if (isset($data['corrects_id'])) {
            $target = $this->latestReport($order);
            if (! $target || $target->id !== (int) $data['corrects_id']) {
                throw ValidationException::withMessages(['corrects_id' => __('Only the latest progress report can be corrected. Reload the PO.')]);
            }
            if (! $this->canCorrect($order, $target)) {
                throw ValidationException::withMessages(['corrects_id' => __('A payment uses this report. Contact Finance to reconcile it.')]);
            }
            if ($quantities !== []) {
                throw ValidationException::withMessages(['quantities' => __('A progress correction cannot change received quantities.')]);
            }
            $prior = $previous->whereKeyNot($target->id)->first();
            if ($prior && ($reported < $prior->progress_bps || $data['received_on'] < $prior->received_on->toDateString())) {
                throw ValidationException::withMessages(['progress' => __('Check the previous report. The correction cannot precede its date or reduce its progress.')]);
            }
        } else {
            $last = $previous->first();
            if ($last && ($reported <= $last->progress_bps || $data['received_on'] < $last->received_on->toDateString())) {
                throw ValidationException::withMessages(['progress' => __('Progress must exceed :progress% and the report date cannot be before :date.', [
                    'progress' => Decimal::percentInput($last->progress_bps), 'date' => $last->received_on->format('d/m/Y'),
                ])]);
            }
        }
        if ($reported === 10000 && ! $this->completeOn($order, $history, $data['received_on'], $quantities)) {
            throw ValidationException::withMessages(['quantities' => __('All service lines must be received by the date of the 100% report.')]);
        }
    }

    private function matchingEvidence(Collection $history, string $digest): ?ServiceReceipt
    {
        return $history->whereNotNull('evidence_path')->sortByDesc('id')->first(function (ServiceReceipt $receipt) use ($digest) {
            if ($receipt->evidence_sha256 !== null) {
                return $receipt->evidence_sha256 === $digest;
            }
            $disk = Storage::disk('scm');

            return $disk->exists($receipt->evidence_path)
                && $disk->checksum($receipt->evidence_path, ['checksum_algo' => 'sha256']) === $digest;
        });
    }

    public function receive(User $actor, int $orderId, array $input, ?UploadedFile $file = null): ServiceReceipt
    {
        $data = Validation::make([...$input, 'evidence' => $file], [
            'token' => 'required|uuid',
            'received_on' => 'required|date_format:Y-m-d|before_or_equal:today',
            'reference' => 'required|string|max:255',
            'notes' => 'nullable|string|max:2000',
            'corrects_id' => 'nullable|integer|min:1',
            'correction_reason' => 'exclude_without:corrects_id|required|string|max:2000',
            'confirm_reuse' => 'sometimes|boolean',
            'progress' => ['required_with:corrects_id', 'nullable', 'regex:/^\d{1,3}(?:[.,]\d{1,2})?$/D'],
            'quantities' => 'sometimes|array|max:500',
            'quantities.*' => ['nullable', 'regex:/^\d{1,12}(?:[.,]\d{1,3})?$/D'],
            'evidence' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'quantities.*.regex' => 'Isi jumlah tanpa pemisah ribuan, maksimal 3 angka desimal.',
            'progress.regex' => __('Enter a percentage above 0 and up to 100, with at most two decimal places.'),
            'progress.required_with' => __('Enter the corrected progress.'),
            'correction_reason.required' => __('Explain why the progress report needs a correction.'),
        ], [
            'received_on' => 'tanggal penerimaan',
            'reference' => 'referensi berita acara atau laporan',
            'evidence' => 'lampiran bukti',
        ])->validate();

        $reported = filled($data['progress'] ?? null) ? Decimal::parse($data['progress']) : null;
        if ($reported !== null && ($reported <= 0 || $reported > 10000)) {
            throw ValidationException::withMessages(['progress' => __('Enter a percentage above 0 and up to 100, with at most two decimal places.')]);
        }
        if ($reported !== null && ! $file) {
            throw ValidationException::withMessages(['evidence' => __('Attach the signed handover or work report showing the cumulative progress.')]);
        }
        $quantities = collect($data['quantities'] ?? [])->filter(fn ($value) => filled($value))
            ->map(fn ($value): int => Decimal::parse($value, 3))->filter()->sortKeys()->all();
        if ($quantities === [] && $reported === null) {
            throw ValidationException::withMessages(['quantities' => 'Isi jumlah diterima pada minimal satu baris jasa.']);
        }

        $filename = $file ? Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 240, '') : null;
        $digest = $file ? hash_file('sha256', $file->getPathname()) : null;
        $fingerprint = hash('sha256', json_encode([
            $data['received_on'], $data['reference'], $data['notes'] ?? null, $quantities,
            $filename, $digest,
            ...($reported !== null ? [$reported] : []),
            ...(isset($data['corrects_id']) ? [(int) $data['corrects_id'], $data['correction_reason']] : []),
        ], JSON_THROW_ON_ERROR));
        $path = $file ? 'service-receipts/'.now()->format('Y/m').'/'.Str::uuid().'.'.$file->extension() : null;
        $written = false;

        try {
            $receipt = DB::transaction(function () use ($actor, $orderId, $data, $quantities, $reported, $fingerprint, $file, $filename, $digest, $path, &$written): ServiceReceipt {
                $order = PurchaseOrder::with('request')->lockForUpdate()->findOrFail($orderId);
                abort_unless($this->canReceive($actor, $order), 403);
                if ($receipt = $order->serviceReceipts()->where('token', $data['token'])->first()) {
                    if ((int) $receipt->accepted_by !== (int) $actor->id || $receipt->payload_hash !== $fingerprint) {
                        throw ValidationException::withMessages(['receipt' => 'Penerimaan ini sudah tersimpan. Periksa riwayat sebelum mencatat penerimaan baru.']);
                    }

                    return $receipt;
                }
                if ($data['received_on'] < $order->issued_at->toDateString()) {
                    throw ValidationException::withMessages(['received_on' => 'Tanggal penerimaan harus pada atau setelah tanggal PO.']);
                }

                $history = $order->serviceReceipts()->with('lines')->get();
                $progress = $this->progress($order, $history);
                $lines = [];
                foreach ($quantities as $position => $quantity) {
                    if (! $progress->has($position) || $quantity > $progress[$position]['remaining']) {
                        throw ValidationException::withMessages(['quantities' => 'Periksa jumlah diterima. Pilih baris PO yang masih terbuka dan gunakan jumlah paling banyak sebesar sisanya.']);
                    }
                    $lines[] = ['position' => $position, 'quantity_milli' => $quantity];
                }

                $match = null;
                if ($reported !== null) {
                    $this->validateReport($order, $history, $data, $reported, $quantities);
                    $match = $this->matchingEvidence($history, $digest);
                    if ($match && ! ($data['confirm_reuse'] ?? false)) {
                        throw ValidationException::withMessages(['confirm_reuse' => __('This file was used for :reference on :date. Check the percentage or choose another file.', [
                            'reference' => $match->reference, 'date' => $match->received_on->format('d/m/Y'),
                        ])]);
                    }
                }
                if ($file) {
                    $written = $file->storeAs(dirname($path), basename($path), 'scm') !== false;
                    if (! $written) {
                        throw new RuntimeException('Bukti penerimaan jasa gagal disimpan.');
                    }
                }
                $receipt = $order->serviceReceipts()->create([
                    'token' => $data['token'], 'payload_hash' => $fingerprint, 'received_on' => $data['received_on'],
                    'reference' => $data['reference'], 'notes' => $data['notes'] ?? null,
                    'accepted_by' => $actor->id, 'accepted_by_name' => $actor->name,
                    'progress_bps' => $reported,
                    'corrects_id' => $data['corrects_id'] ?? null, 'correction_reason' => $data['correction_reason'] ?? null,
                    'evidence_sha256' => $digest, 'reused_evidence_id' => $match?->id,
                    'evidence_path' => $path, 'evidence_name' => $filename, 'evidence_mime' => $file?->getMimeType(),
                ]);
                $receipt->lines()->createMany($lines);
                app(Workflow::class)->audit($actor, $receipt, $receipt->corrects_id ? 'koreksi_progres_jasa' : 'penerimaan_jasa', [
                    'purchase_order_id' => $order->id, 'reference' => $receipt->reference, 'lines' => $lines, 'progress_bps' => $reported,
                    'corrects_id' => $receipt->corrects_id, 'reused_evidence_id' => $receipt->reused_evidence_id,
                ], $order->request_id, $receipt->correction_reason);

                return $receipt;
            }, 3);
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('scm')->delete($path);
            }
            throw $exception;
        }

        if ($written && $receipt->evidence_path !== $path) {
            Storage::disk('scm')->delete($path);
        }

        return $receipt;
    }
}
