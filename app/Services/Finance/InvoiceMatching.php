<?php

namespace App\Services\Finance;

use App\Models\FinancePoPayment;
use App\Models\Scm\PurchaseOrder;
use App\Services\Scm\Decimal;
use App\Services\Scm\Validation;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class InvoiceMatching
{
    public function applies(PurchaseOrder $order, FinancePoPayment $payment): bool
    {
        return $order->request->kind === 'PR' && $order->status !== 'cancelled'
            && $payment->timing === 'after_receipt' && $payment->kind !== 'dp'
            && $payment->status !== 'cancelled';
    }

    public function parseLines(PurchaseOrder $order, array $input): array
    {
        $lines = array_values($order->snapshot['lines'] ?? []);
        $data = Validation::make(['invoiceLines' => $input], [
            'invoiceLines' => 'required|array|max:'.count($lines),
            'invoiceLines.*' => 'array:quantity,price',
            'invoiceLines.*.quantity' => ['nullable', 'regex:/^\d{1,12}(?:[.,]\d{1,3})?$/D'],
            'invoiceLines.*.price' => ['nullable', 'regex:/^\d{1,12}(?:[.,]\d{1,2})?$/D'],
        ], [
            'invoiceLines.*.quantity.regex' => __('Enter quantities with up to three decimal places.'),
            'invoiceLines.*.price.regex' => __('Enter unit prices with up to two decimal places.'),
        ])->validate();
        $result = [];
        foreach ($data['invoiceLines'] as $index => $row) {
            if (! is_int($index) || ! isset($lines[$index])) {
                throw ValidationException::withMessages(['invoiceLines' => __('Check the PO line numbers.')]);
            }
            if (blank($row['quantity'] ?? null) && blank($row['price'] ?? null)) {
                continue;
            }
            $qty = filled($row['quantity'] ?? null) ? Decimal::parse($row['quantity'], 3) : 0;
            if ($qty <= 0 || ! filled($row['price'] ?? null)) {
                throw ValidationException::withMessages(['invoiceLines' => __('Enter a positive quantity and a unit price for line :line.', ['line' => $index + 1])]);
            }
            $result[$index] = ['quantity_milli' => $qty, 'price_minor' => Decimal::parse($row['price'])];
        }
        if (! $result) {
            throw ValidationException::withMessages(['invoiceLines' => __('Enter at least one invoice line.')]);
        }

        return $result;
    }

    private function sourceId(PurchaseOrder $order, array $line, int $position): ?int
    {
        if (! empty($line['request_item_id'])) {
            return (int) $line['request_item_id'];
        }
        $cbe = $order->cbe;
        if (! $cbe || blank($order->snapshot['quotation_number'] ?? null)) {
            return null;
        }
        $quotes = collect($cbe->snapshot['quotes'] ?? [])->filter(fn ($quote) =>
            isset($quote['vendor']['id']) && (int) $quote['vendor']['id'] === (int) $cbe->selected_vendor_id
            && ($quote['number'] ?? null) === $order->snapshot['quotation_number']);
        if ($quotes->count() !== 1) {
            return null;
        }
        $original = array_values($quotes->first()['lines'] ?? [])[$position] ?? [];
        $id = $original['request_item_id'] ?? null;
        $item = collect($cbe->snapshot['items'] ?? [])->firstWhere('id', $id);
        if (! $id || ! $item || ($item['name'] ?? '') !== ($line['name'] ?? '')
            || ($item['specification'] ?? '') !== ($line['specification'] ?? '')
            || ($original['unit'] ?? null) !== ($line['unit'] ?? null)
            || (int) ($original['price_minor'] ?? -1) !== (int) ($line['price_minor'] ?? -2)
            || (int) ($original['quantity_milli'] ?? -1) !== (int) ($line['quantity_milli'] ?? -2)) {
            return null;
        }

        return (int) $id;
    }

    public function compare(PurchaseOrder $order, FinancePoPayment $payment, Collection $payments, Collection $receipts, array $input): array
    {
        $date = ($payment->paid_on ?? today())->toDateString();
        $received = $receipts->filter(fn ($receipt) => $receipt->received_on->toDateString() <= $date)
            ->flatMap(fn ($receipt) => $receipt->movements)->where('type', 'pr_receipt')
            ->groupBy('request_item_id')->map(fn ($group) => (int) $group->sum('quantity_milli'));
        $other = [];
        $duplicate = false;
        $unchecked = 0;
        foreach ($payments as $sibling) {
            if ($sibling->id === $payment->id || ! $this->applies($order, $sibling)) {
                continue;
            }
            if (filled($payment->invoice_number) && strcasecmp(trim($payment->invoice_number), trim((string) $sibling->invoice_number)) === 0) {
                $duplicate = true;
            }
            if ($payment->paid_on && (! $sibling->paid_on || $sibling->paid_on->toDateString() > $date)) {
                continue;
            }
            if (! $sibling->invoice_check) {
                $unchecked++;
            }
            foreach ($sibling->invoice_check['input'] ?? [] as $index => $row) {
                $other[$index] = ($other[$index] ?? 0) + $row['quantity_milli'];
            }
        }
        $lines = [];
        $review = $duplicate;
        $orderedLines = array_values($order->snapshot['lines'] ?? []);
        $sources = collect($orderedLines)->map(fn ($line, $index) => $this->sourceId($order, $line, $index));
        $occurrences = $sources->filter()->countBy();
        foreach ($orderedLines as $index => $line) {
            $source = $occurrences->get($sources[$index]) === 1 ? $sources[$index] : null;
            $accepted = $source ? (int) $received->get($source, 0) : null;
            $previous = $other[$index] ?? 0;
            $row = $input[$index] ?? null;
            $total = $previous + ($row['quantity_milli'] ?? 0);
            $ordered = $line['quantity_milli'] ?? null;
            $price = $line['price_minor'] ?? null;
            $excess = $accepted === null ? null : max(0, $total - $accepted);
            $aboveOrder = $ordered !== null && $total > $ordered;
            $priceDiffers = $row && $row['price_minor'] !== $price;
            if ($row && ($excess === null || $excess > 0 || $aboveOrder || $ordered === null || $priceDiffers)) {
                $review = true;
            }
            $lines[] = compact('source', 'accepted', 'previous', 'ordered', 'price', 'excess', 'aboveOrder', 'priceDiffers');
        }

        return compact('date', 'lines', 'review', 'duplicate', 'unchecked');
    }
}
