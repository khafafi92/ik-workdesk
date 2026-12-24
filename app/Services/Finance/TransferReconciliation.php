<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Services\Scm\Decimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransferReconciliation
{
    public const ACTION = 'rekonsiliasi_transfer_po';

    public function key(int $orderId, string $currency, string $date, string $reference): string
    {
        return hash('sha256', json_encode([$orderId, $currency, $date, Str::lower(trim($reference))], JSON_THROW_ON_ERROR));
    }

    public function groups(Collection $payments): array
    {
        $groups = [];
        $ids = [];
        foreach ($payments->sortBy('id') as $payment) {
            if ($payment->status !== 'paid' || ! $payment->paid_on || blank($payment->payment_reference)) {
                continue;
            }
            $reference = trim($payment->payment_reference);
            $key = $this->key($payment->purchase_order_id, $payment->currency, $payment->paid_on->toDateString(), $reference);
            $groups[$key] ??= [
                'reference' => $reference, 'date' => $payment->paid_on->format('d/m/Y'),
                'currency' => $payment->currency, 'count' => 0, 'amount' => 0, 'history' => [],
                'anchor' => $payment->id, 'allocations' => [], 'accounts' => [],
            ];
            $groups[$key]['count']++;
            $groups[$key]['amount'] += $payment->amount_minor;
            $groups[$key]['allocations'][] = [
                'id' => $payment->id, 'description' => $payment->description, 'amount_minor' => $payment->amount_minor,
                'proof_id' => $payment->files->firstWhere('type', 'proof')?->id,
            ];
            $bank = $payment->vendor_bank_snapshot;
            if (filled($bank['bank_account_number'] ?? null)) {
                $groups[$key]['accounts'][] = Str::lower(trim($bank['bank_name'] ?? '')).'|'.trim($bank['bank_account_number']);
            }
            $ids[$payment->id] = $key;
        }

        $shared = array_filter($ids, fn ($key) => $groups[$key]['count'] > 1);
        if ($shared) {
            $events = DB::table('finance_po_payment_events')->where('action', self::ACTION)
                ->whereIn('payment_id', array_keys($shared))->orderByDesc('id')->get();
            foreach ($events as $event) {
                $key = $shared[$event->payment_id];
                $check = json_decode($event->details, true, flags: JSON_THROW_ON_ERROR);
                if ($check['key'] === $key) {
                    $groups[$key]['history'][] = [...$check, 'id' => $event->id, 'note' => $event->reason];
                }
            }
        }
        foreach ($groups as $key => $group) {
            $latest = $group['history'][0] ?? null;
            $groups[$key]['bank_differs'] = count(array_unique($group['accounts'])) > 1;
            $groups[$key]['bank_missing'] = count($group['accounts']) !== $group['count'];
            unset($groups[$key]['accounts']);
            $groups[$key]['version'] = hash('sha256', json_encode([$key, $group['allocations'], $latest['id'] ?? 0], JSON_THROW_ON_ERROR));
            $groups[$key]['difference'] = $latest ? $latest['transfer_minor'] - $group['amount'] : null;
            $groups[$key]['changed'] = $latest && $latest['allocations'] !== $group['allocations'];
        }

        return $groups;
    }

    public function open(User $actor, int $orderId, int $paymentId): array
    {
        $order = app(PoPayments::class)->order($actor, $orderId);
        $groups = $this->groups($order->payments()->where('status', 'paid')->with('files')->get());

        return $this->findShared($groups, $paymentId);
    }

    private function findShared(array $groups, int $paymentId): array
    {
        foreach ($groups as $key => $group) {
            if ($group['count'] > 1 && $group['anchor'] === $paymentId) {
                return ['key' => $key, ...$group];
            }
        }

        throw ValidationException::withMessages(['transfer' => __('Reopen the PO and select a shared transfer.')]);
    }

    public function save(User $actor, int $orderId, int $paymentId, string $version, string $amount, string $note): array
    {
        $amount = trim($amount);
        $note = trim($note);
        if (! preg_match('/^\d{1,12}(?:[.,]\d{1,2})?$/D', $amount) || Decimal::parse($amount) <= 0) {
            throw ValidationException::withMessages(['transferAmount' => __('Enter the positive amount on the receipt without thousands separators, with up to two decimals.')]);
        }
        if (mb_strlen($note) > 1000) {
            throw ValidationException::withMessages(['transferNote' => __('Limit the review note to 1,000 characters.')]);
        }
        $minor = Decimal::parse($amount);

        return DB::transaction(function () use ($actor, $orderId, $paymentId, $version, $minor, $note) {
            $order = app(PoPayments::class)->orders($actor)->lockForUpdate()->findOrFail($orderId);
            $payments = $order->payments()->where('status', 'paid')->with('files')->lockForUpdate()->get();
            $group = $this->findShared($this->groups($payments), $paymentId);
            if ($group['version'] !== $version || $order->status === 'cancelled') {
                throw ValidationException::withMessages(['transfer' => __('The allocation or review changed. Reopen the transfer before saving.')]);
            }
            $disk = Storage::disk('scm');
            $hashes = [];
            $byId = $payments->keyBy('id');
            foreach ($group['allocations'] as $line) {
                $proof = $byId[$line['id']]->files->firstWhere('type', 'proof');
                if (! $proof || ! $disk->exists($proof->path)
                    || ! ($digest = $disk->checksum($proof->path, ['checksum_algo' => 'sha256']))) {
                    throw ValidationException::withMessages(['transfer' => __('Payment evidence is missing for installment #:id. Check the file before saving.', ['id' => $line['id']])]);
                }
                $hashes[] = $digest;
            }
            $details = [
                'key' => $group['key'], 'order_id' => $orderId, 'reference' => $group['reference'],
                'date' => $group['date'], 'currency' => $group['currency'], 'allocations' => $group['allocations'],
                'allocated_minor' => $group['amount'], 'transfer_minor' => $minor,
                'difference_minor' => $minor - $group['amount'], 'files_differ' => count(array_unique($hashes)) > 1,
                'bank_differs' => $group['bank_differs'], 'bank_missing' => $group['bank_missing'],
                'name' => $actor->name, 'checked_at' => now()->format('d/m/Y H:i'),
            ];
            DB::table('finance_po_payment_events')->insert([
                'payment_id' => $paymentId, 'actor_id' => $actor->id, 'action' => self::ACTION,
                'details' => json_encode($details, JSON_THROW_ON_ERROR), 'reason' => $note === '' ? null : $note, 'created_at' => now(),
            ]);

            return $details;
        }, 3);
    }
}
