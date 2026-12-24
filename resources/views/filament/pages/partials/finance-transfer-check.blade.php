@php
    $money = fn (int $value) => \App\Services\Scm\Decimal::money($value, $group['currency']);
    $latest = $group['history'][0] ?? null;
    $editing = $transferPayment === $group['anchor'];
@endphp
<section class="finance-sheet-form finance-transfer" wire:key="transfer-{{ $group['anchor'] }}" aria-labelledby="transfer-title-{{ $group['anchor'] }}">
    <h3 id="transfer-title-{{ $group['anchor'] }}">{{ __('Shared transfer') }} · {{ $group['reference'] }}</h3>
    <p class="finance-sheet-intro">{{ __('Reference :reference on :date covers :count installments on this PO, totaling :total. Check the allocation against the transfer receipt.', [
        'reference' => $group['reference'], 'date' => $group['date'], 'count' => $group['count'], 'total' => $money($group['amount']),
    ]) }}</p>
    <div role="status">
        @if($latest)
            <p>{{ __('Last recorded transfer amount') }} {{ $money($latest['transfer_minor']) }}</p>
            @if($group['changed'])<strong>{{ __('Allocations changed. Review this transfer again.') }}</strong>@endif
            @if($group['difference'] < 0)
                <p><strong>{{ __('Allocated above the receipt amount by :amount', ['amount' => $money(-$group['difference'])]) }}</strong></p>
            @elseif($group['difference'] > 0)
                <p><strong>{{ __('Unallocated on this PO: :amount', ['amount' => $money($group['difference'])]) }}</strong></p>
            @elseif(! $group['changed'])
                <strong>{{ __('Allocated amount matches the receipt amount entered.') }}</strong>
            @endif
            @if($latest['files_differ'])<p>{{ __('Evidence files differ. Check whether they show the same transfer.') }}</p>@endif
        @else
            <p>{{ __('Transfer amount not checked yet.') }}</p>
        @endif
        @if($group['bank_differs'])<p>{{ __('Recipient accounts differ across installments. Check the bank details.') }}</p>@endif
        @if($group['bank_missing'])<p>{{ __('Some installments have no recorded bank account. Verify the recipient on the receipt.') }}</p>@endif
    </div>
    @if($editing && $transferVersion === $group['version'])
        <form wire:submit="saveTransfer">
            <fieldset wire:loading.attr="disabled" wire:target="saveTransfer,closeTransfer">
                <legend>{{ __('Installment allocations') }}</legend>
                <ul>
                    @foreach($group['allocations'] as $part)
                        <li>#{{ $part['id'] }} · {{ $part['description'] }} · {{ $money($part['amount_minor']) }}
                            @if($part['proof_id'])
                                <a href="{{ route('finance.payment-file', $part['proof_id']) }}">{{ __('Download receipt #:id', ['id' => $part['id']]) }}</a>
                            @else
                                {{ __('Payment evidence missing') }}
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="scm-grid">
                    <x-scm.field model="transferAmount" :label="__('Amount on transfer receipt (:currency)', ['currency' => $group['currency']])"
                        :help="__('Enter the full transfer once, without thousands separators.')" inputmode="decimal" maxlength="15" required />
                    <x-scm.field model="transferNote" :label="__('Review note (optional)')" multiline maxlength="1000" />
                </div>
                <div class="scm-actions">
                    <x-filament::button type="submit">{{ __('Save transfer review') }}</x-filament::button>
                    <x-filament::button type="button" color="gray" wire:click="closeTransfer">{{ __('Back') }}</x-filament::button>
                </div>
            </fieldset>
        </form>
    @else
        <div class="scm-actions">
            <x-filament::button type="button" color="gray" wire:click="prepareTransfer({{ $group['anchor'] }})" wire:loading.attr="disabled">
                {{ __('Review transfer') }}
            </x-filament::button>
        </div>
    @endif
    @if($latest)
        <details>
            <summary>{{ __('Transfer review history') }} ({{ count($group['history']) }})</summary>
            @foreach($group['history'] as $entry)
                <div wire:key="transfer-review-{{ $entry['id'] }}">
                    <p><strong>{{ $entry['name'] }}</strong> · {{ $entry['checked_at'] }}</p>
                    <p>{{ __('Transfer') }} {{ $money($entry['transfer_minor']) }} · {{ __('Allocated') }} {{ $money($entry['allocated_minor']) }}
                        · {{ __('Transfer minus allocation') }} {{ $money($entry['difference_minor']) }}</p>
                    <ul>
                        @foreach($entry['allocations'] as $part)
                            <li>#{{ $part['id'] }} · {{ $part['description'] }} · {{ $money($part['amount_minor']) }}</li>
                        @endforeach
                    </ul>
                    @if($entry['note'] !== null)<p class="scm-po-preline">{{ $entry['note'] }}</p>@endif
                </div>
            @endforeach
        </details>
    @endif
</section>
