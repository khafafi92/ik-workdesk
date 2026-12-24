<section class="scm-service-receipts" aria-labelledby="scm-service-receipts-{{ $order->id }}">
    <header>
        <h3 id="scm-service-receipts-{{ $order->id }}">{{ __('Penerimaan Jasa') }}</h3>
        <p>PO {{ $order->number }}</p>
    </header>

    @php
        $openLines = $progress->contains(fn ($line) => $line['remaining'] > 0);
        $quantity = \App\Services\Scm\Decimal::quantityInput(...);
        $documented = $latest?->progress_bps;
        $correcting = $history->get($correctingId);
        $replaced = $history->whereNotNull('corrects_id')->keyBy('corrects_id');
    @endphp

    @if ($progress->isEmpty())
        <p role="status">{{ __('Rincian jasa pada PO belum tersedia.') }}</p>
    @else
        <p role="status">
            @if ($order->status === 'cancelled')
                {{ __('PO dibatalkan.') }}
            @elseif (! $openLines)
                {{ __('Seluruh jasa pada PO sudah diterima.') }}
            @elseif (! $progress->contains(fn ($line) => $line['accepted'] > 0))
                {{ __('Belum ada jasa yang diterima.') }}
            @else
                {{ __('Sebagian jasa sudah diterima.') }}
            @endif
        </p>
        @if ($documented !== null)
            <p>{{ __('Documented work progress') }} <strong>{{ \App\Services\Scm\Decimal::percentInput($documented) }}%</strong></p>
            @if ($canRecord && ! $correcting)
                @if ($canCorrect)
                    <x-filament::button type="button" color="gray" wire:click="startCorrection({{ $latest->id }})"
                        wire:loading.attr="disabled" wire:target="save,evidence,startCorrection">
                        {{ __('Correct latest progress report') }}
                    </x-filament::button>
                @else
                    <p class="scm-help">{{ __('A payment uses this report. Contact Finance to reconcile it.') }}</p>
                @endif
            @endif
        @endif

        <form wire:submit="save" wire:key="receipt-form-{{ $token }}">
            @if ($correcting)
                <p role="status">{{ __('Correcting :reference. Received quantities stay the same.', ['reference' => $correcting->reference]) }}</p>
            @endif
            <ul class="scm-service-receipt-lines">
                @foreach ($progress as $position => $line)
                    <li wire:key="service-line-{{ $order->id }}-{{ $position }}">
                        <div>
                            <strong>{{ $position }}. {{ $line['name'] }}</strong>
                            <dl>
                                <div><dt>{{ __('Dipesan') }}</dt><dd>{{ $quantity($line['ordered']) }} {{ $line['unit'] }}</dd></div>
                                <div><dt>{{ __('Diterima') }}</dt><dd>{{ $quantity($line['accepted']) }} {{ $line['unit'] }}</dd></div>
                                <div><dt>{{ __('Sisa') }}</dt><dd>{{ $quantity($line['remaining']) }} {{ $line['unit'] }}</dd></div>
                            </dl>
                        </div>
                        @if ($canRecord && ! $correcting && $line['remaining'] > 0)
                            <x-scm.field model="receipt.quantities.{{ $position }}" :label="__('Jumlah diterima untuk baris :line', ['line' => $position])" inputmode="decimal" maxlength="16" />
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($canRecord && ($correcting || $openLines || $documented < 10000))
                <div class="scm-grid">
                    <x-scm.field model="receipt.received_on" :label="__('Tanggal penerimaan')" type="date" required
                        :min="$order->issued_at->toDateString()" :max="today()->toDateString()" />
                    <x-scm.field model="receipt.reference" :label="__('Referensi BAST atau laporan pekerjaan')" maxlength="255" required />
                    <x-scm.field model="receipt.progress" :label="__('Cumulative work progress (%)')" inputmode="decimal" maxlength="6"
                        :required="$correcting || ! $openLines" :help="$correcting ? __('Enter the corrected progress.') : __('Enter the percentage shown in the report, for example 70 after 50. Leave quantities blank for a progress report only. At 100%, record all remaining quantities.')" />
                    @if ($correcting)
                        <x-scm.field model="receipt.correction_reason" :label="__('Reason for correction')" maxlength="2000" required multiline />
                    @endif
                    <x-scm.field model="receipt.notes" :label="__('Catatan pemeriksaan')" maxlength="2000" multiline />
                    <x-scm.field model="evidence" :label="__('Lampiran bukti')" type="file" accept=".pdf,.jpg,.jpeg,.png"
                        :required="$correcting || ! $openLines" :help="__('A progress percentage requires a handover or work report. Upload a PDF, JPG or PNG up to 10 MB.')" />
                </div>

                @if ($errors->any())
                    <ul class="scm-service-receipt-errors" role="alert">
                        @foreach ($errors->all() as $error)
                            <li>{{ __($error) }}</li>
                        @endforeach
                    </ul>
                @endif

                @if ($errors->has('confirm_reuse') || $confirmReuse)
                    <label class="scm-check">
                        <input type="checkbox" wire:model="confirmReuse" />
                        <span>{{ __('I checked that this file supports the reported percentage.') }}</span>
                    </label>
                @endif
                <div class="scm-actions">
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save,evidence">
                        {{ $correcting ? __('Save correction') : ($openLines ? __('Konfirmasi penerimaan jasa') : __('Save progress report')) }}
                    </x-filament::button>
                    @if ($correcting)
                        <x-filament::button type="button" color="gray" wire:click="cancelCorrection" wire:loading.attr="disabled">
                            {{ __('Cancel correction') }}
                        </x-filament::button>
                    @endif
                    <span wire:loading wire:target="save,evidence" role="status">{{ __('Memproses penerimaan…') }}</span>
                </div>
            @endif
        </form>
    @endif

    @if ($history->isNotEmpty())
        <h4>{{ __('Riwayat penerimaan') }}</h4>
        <ol class="scm-service-receipt-history">
            @foreach ($history as $record)
                <li wire:key="service-receipt-{{ $record->id }}">
                    <strong>{{ $record->reference }}</strong>
                    @if ($replaced->has($record->id))
                        <p>#{{ $record->id }} · {{ __('Replaced by report #:id', ['id' => $replaced[$record->id]->id]) }}</p>
                    @endif
                    @if ($record->corrects_id)
                        <p>{{ __('Report #:id corrects #:original', ['id' => $record->id, 'original' => $record->corrects_id]) }} · {{ $record->created_at->format('d/m/Y H:i') }}</p>
                        <p class="scm-po-preline">{{ $record->correction_reason }}</p>
                    @endif
                    @if ($record->reused_evidence_id)
                        <p>{{ __('Same evidence as :reference', ['reference' => $history[$record->reused_evidence_id]->reference]) }}</p>
                    @endif
                    @if ($record->progress_bps !== null)
                        <p>{{ __('Documented work progress') }} {{ \App\Services\Scm\Decimal::percentInput($record->progress_bps) }}%</p>
                    @endif
                    <p>{{ $record->received_on->format('d/m/Y') }} · {{ __('Diterima oleh :name', ['name' => $record->accepted_by_name]) }}</p>
                    <ul>
                        @foreach ($record->lines as $line)
                            <li>{{ $progress[$line->position]['name'] ?? __('Baris PO :line', ['line' => $line->position]) }}
                                · {{ $quantity($line->quantity_milli) }} {{ $progress[$line->position]['unit'] ?? '' }}</li>
                        @endforeach
                    </ul>
                    @if ($record->notes)<p class="scm-po-preline">{{ $record->notes }}</p>@endif
                    @if ($record->evidence_path)<a href="{{ route('scm.service-receipt-download', $record) }}">{{ __('Unduh :file', ['file' => $record->evidence_name]) }}</a>@endif
                </li>
            @endforeach
        </ol>
    @endif
</section>
