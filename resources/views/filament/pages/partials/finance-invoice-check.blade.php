@php
    $quantity = \App\Services\Scm\Decimal::quantityInput(...);
    $money = fn ($value) => \App\Services\Scm\Decimal::money($value, $currency);
    $saved = $selected->invoice_check;
@endphp
<form class="finance-sheet-form" wire:submit="saveCheck" wire:key="invoice-check-{{ $selected->id }}">
    <fieldset wire:loading.attr="disabled" wire:target="saveCheck">
        <legend>{{ __('Check invoice lines') }} · {{ $selected->invoice_number ?: $selected->description }}</legend>
        <p>{{ __('Enter the invoiced quantity and unit price before tax and discounts. Leave unbilled lines blank.') }}</p>
        <p>{{ __('Goods received through :date. Differences do not block payment.', ['date' => $comparison['date']]) }}</p>
        @if($comparison['unchecked'])
            <p role="status">{{ __('Other installments without line details excluded from the calculation: :count.', ['count' => $comparison['unchecked']]) }}</p>
        @endif
        @if($comparison['duplicate'])
            <p role="alert">{{ __('Another installment has this invoice number. Check the allocation before counting the same goods twice.') }}</p>
        @endif
        @if($saved)
            <p role="status">{{ __('Last check by :name on :date', ['name' => $saved['name'], 'date' => \Illuminate\Support\Carbon::parse($saved['checked_at'])->format('d/m/Y H:i')]) }}</p>
            @if($saved['invoice_number'] !== $selected->invoice_number)
                <p role="alert">{{ __('The invoice number changed. Check the lines again.') }}</p>
            @endif
        @endif
        @foreach(array_values($order->snapshot['lines'] ?? []) as $index => $line)
            @php
                $match = $comparison['lines'][$index];
                $row = $saved['input'][$index] ?? null;
            @endphp
            <div wire:key="invoice-{{ $selected->id }}-{{ $index }}">
                <strong>{{ $index + 1 }}. {{ $line['name'] ?? '' }} · {{ $line['unit'] ?? '' }}</strong>
                <p>{{ __('Ordered') }} {{ $match['ordered'] !== null ? $quantity($match['ordered']) : '—' }} ·
                    {{ __('PO unit price') }} {{ $match['price'] !== null ? $money($match['price']) : '—' }} ·
                    {{ __('Received') }} {{ $match['accepted'] !== null ? $quantity($match['accepted']) : '—' }} ·
                    {{ __('Other invoices') }} {{ $quantity($match['previous']) }}</p>
                <div class="scm-grid">
                    <x-scm.field model="invoiceLines.{{ $index }}.quantity" :label="__('Invoice quantity, line :line', ['line' => $index + 1])" inputmode="decimal" maxlength="16" />
                    <x-scm.field model="invoiceLines.{{ $index }}.price" :label="__('Invoice unit price, line :line (:currency)', ['line' => $index + 1, 'currency' => $currency])" inputmode="decimal" maxlength="15" />
                </div>
                @if($match['accepted'] === null || $match['ordered'] === null || $match['price'] === null)
                    <p role="status">{{ __('Cannot verify this PO line. Compare the invoice with the original receipt.') }}</p>
                @endif
                @if($row)
                    <p>{{ __('Saved invoice line') }} · {{ $quantity($row['quantity_milli']) }} × {{ $money($row['price_minor']) }}</p>
                    @if($match['excess'])
                        <p role="alert">{{ __('Total billed exceeds receipts by :quantity :unit.', ['quantity' => $quantity($match['excess']), 'unit' => $line['unit'] ?? '']) }}</p>
                    @endif
                    @if($match['aboveOrder'])<p role="alert">{{ __('Total billed exceeds the ordered quantity.') }}</p>@endif
                    @if($match['priceDiffers'] && $match['price'] !== null)
                        <p role="alert">{{ __('Unit price difference (invoice minus PO)') }} {{ $money($row['price_minor'] - $match['price']) }}</p>
                    @endif
                @endif
            </div>
        @endforeach
        <div class="scm-actions">
            <x-filament::button type="submit">{{ __('Save invoice check') }}</x-filament::button>
            <x-filament::button type="button" color="gray" wire:click="$set('paymentAction', '')">{{ __('Back') }}</x-filament::button>
        </div>
    </fieldset>
</form>
