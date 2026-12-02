@if($finalCbe && $selectedQuote)
<section class="scm-doc-card" aria-label="Hasil pengadaan untuk permintaan ini">
    <h3>Hasil pengadaan {{ $record->number }}</h3>
    <dl class="scm-doc-meta">
        <div><dt>Vendor dibandingkan</dt><dd>{{ count($finalCbe->snapshot['quotes']) }} vendor</dd></div>
        <div><dt>Vendor terpilih</dt><dd><strong>{{ $selectedQuote['vendor']['name'] }}</strong></dd></div>
        <div><dt>Alasan pemilihan</dt><dd>{{ $finalCbe->selection_reason ?: '-' }}</dd></div>
    </dl>
    <div class="scm-result-grid">
        <div class="scm-result-subcard">
            <h4>Lampiran CBE</h4>
            <div class="scm-doc-links">
                <a href="{{ route('scm.print', $finalCbe) }}" target="_blank" rel="noopener">Buka {{ $finalCbe->number }} untuk cetak / simpan PDF</a>
                @foreach($finalCbeAttachments as $file)
                    <a href="{{ route('scm.download', $file) }}">Unduh lampiran CBE: {{ $file->original_name }}</a>
                @endforeach
            </div>
        </div>
        <div class="scm-result-subcard">
            <h4>Penawaran harga vendor terpilih</h4>
            <dl class="scm-doc-meta">
                <div><dt>Penawaran</dt><dd>{{ $selectedQuote['number'] }} · Versi {{ $selectedQuote['version'] }} · {{ \App\Services\Scm\Decimal::money($selectedQuote['total_minor'], $selectedQuote['currency']) }}</dd></div>
                @if(isset($selectedQuote['evaluation']))<div><dt>Total setelah evaluasi CBE</dt><dd><strong>{{ \App\Services\Scm\Decimal::money($finalCbe->final_minor, $selectedQuote['currency']) }}</strong> ({{ $selectedQuote['evaluation']['non_pkp'] ? 'Non PKP: PPN tidak aktif' : 'PPN '.$selectedQuote['evaluation']['vat_percent'].'%' }})</dd></div>@endif
                <div><dt>Waktu penyediaan</dt><dd>{{ $selectedQuote['lead_time'] ?: '-' }}</dd></div>
                <div><dt>Syarat pembayaran</dt><dd>{{ $selectedQuote['payment_terms'] ?: '-' }}</dd></div>
            </dl>
            <div class="scm-doc-links">
                <a href="{{ route('scm.selected-quotation', $finalCbe) }}" target="_blank" rel="noopener">Buka rincian penawaran terpilih untuk cetak / simpan PDF</a>
                @foreach($selectedQuotation?->attachments ?? [] as $file)
                    <a href="{{ route('scm.download', $file) }}">Unduh penawaran vendor terpilih: {{ $file->original_name }}</a>
                @endforeach
            </div>
            @if(($selectedQuotation?->attachments ?? collect())->isEmpty())
                <p class="scm-help">File penawaran vendor terpilih belum dilampirkan. Rincian harga tercatat pada CBE final.</p>
            @endif
        </div>
    </div>
</section>
@endif
