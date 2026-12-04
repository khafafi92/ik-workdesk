@if($finalCbe && $selectedQuote)
<section class="scm-doc-card" aria-label="{{ __('Hasil pengadaan untuk permintaan ini') }}">
    <h3>{{ __('Hasil pengadaan :number', ['number' => $record->number]) }}</h3>
    <dl class="scm-doc-meta">
        <div><dt>{{ __('Vendor dibandingkan') }}</dt><dd>{{ count($finalCbe->snapshot['quotes']) }} vendor</dd></div>
        <div><dt>{{ __('Vendor terpilih') }}</dt><dd><strong>{{ $selectedQuote['vendor']['name'] }}</strong></dd></div>
        <div><dt>{{ __('Alasan pemilihan') }}</dt><dd>{{ $finalCbe->selection_reason ?: '-' }}</dd></div>
    </dl>
    <div class="scm-result-grid">
        <div class="scm-result-subcard">
            <h4>{{ __('Lampiran CBE') }}</h4>
            <div class="scm-doc-links">
                <a href="{{ route('scm.print', $finalCbe) }}" target="_blank" rel="noopener">{{ __('Buka :number untuk cetak / simpan PDF', ['number' => $finalCbe->number]) }}</a>
                @foreach($finalCbeAttachments as $file)
                    <a href="{{ route('scm.download', $file) }}">{{ __('Unduh lampiran CBE: :file', ['file' => $file->original_name]) }}</a>
                @endforeach
            </div>
        </div>
        <div class="scm-result-subcard">
            <h4>{{ __('Penawaran harga vendor terpilih') }}</h4>
            <dl class="scm-doc-meta">
                <div><dt>{{ __('Penawaran') }}</dt><dd>{{ $selectedQuote['number'] }} · {{ __('Versi :number', ['number' => $selectedQuote['version']]) }} · {{ \App\Services\Scm\Decimal::money($selectedQuote['total_minor'], $selectedQuote['currency']) }}</dd></div>
                @if(isset($selectedQuote['evaluation']))<div><dt>{{ __('Total setelah evaluasi CBE') }}</dt><dd><strong>{{ \App\Services\Scm\Decimal::money($finalCbe->final_minor, $selectedQuote['currency']) }}</strong> ({{ $selectedQuote['evaluation']['non_pkp'] ? __('Non PKP: PPN tidak aktif') : __('PPN :rate%', ['rate' => $selectedQuote['evaluation']['vat_percent']]) }})</dd></div>@endif
                <div><dt>{{ __('Waktu penyediaan') }}</dt><dd>{{ $selectedQuote['lead_time'] ?: '-' }}</dd></div>
                <div><dt>{{ __('Syarat pembayaran') }}</dt><dd>{{ $selectedQuote['payment_terms'] ?: '-' }}</dd></div>
            </dl>
            <div class="scm-doc-links">
                <a href="{{ route('scm.selected-quotation', $finalCbe) }}" target="_blank" rel="noopener">{{ __('Buka rincian penawaran terpilih untuk cetak / simpan PDF') }}</a>
                @foreach($selectedQuotation?->attachments ?? [] as $file)
                    <a href="{{ route('scm.download', $file) }}">{{ __('Unduh penawaran vendor terpilih: :file', ['file' => $file->original_name]) }}</a>
                @endforeach
            </div>
            @if(($selectedQuotation?->attachments ?? collect())->isEmpty())
                <p class="scm-help">{{ __('File penawaran vendor terpilih belum dilampirkan. Rincian harga tercatat pada CBE final.') }}</p>
            @endif
        </div>
    </div>
</section>
@endif
