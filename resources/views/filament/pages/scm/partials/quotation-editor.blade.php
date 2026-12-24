@php
    $goods = $record->kind === 'PR';
    $nonPkpQuote = $quotationRegisteredNonPkp ?? ($quotation['non_pkp'] ?? false);
    $quoteMoney = fn ($amount) => \App\Services\Scm\Decimal::money($amount, $quotation['currency'] ?? 'IDR');
@endphp
<form wire:submit="saveQuotation" class="scm-item" wire:key="quotation-editor-{{ $quotationCandidateId }}">
<h3>{{ __('Penawaran:') }} {{ $record->candidates->firstWhere('id', $quotationCandidateId)?->vendor->name }}</h3>
@if($goods)
    <p>{{ __('Masukkan harga sebelum PPN tanpa pemisah ribuan. Gunakan koma untuk desimal. Satu tarif berlaku untuk semua barang dan biaya tambahan dalam penawaran ini.') }}</p>
@else
    <p>{{ __('Masukkan harga, pajak, dan diskon sesuai penawaran jasa. Gunakan koma untuk desimal dan jangan gunakan pemisah ribuan.') }}</p>
@endif
<div class="scm-grid">
    <x-scm.field model="quotation.number" :label="__('Nomor quotation')" required /><x-scm.field model="quotation.date" :label="__('Tanggal quotation')" type="date" required /><x-scm.field model="quotation.valid_until" :label="__('Berlaku sampai')" type="date" />
    <x-scm.select model="quotation.currency" :label="__('Mata uang')" :options="array_combine(config('scm.currencies'), config('scm.currencies'))" :live="$goods" required />
    <x-scm.field model="quotation.lead_time" :label="__('Waktu penyediaan')" required />
    <x-scm.field model="quotation.payment_terms" :label="__('Syarat pembayaran')" multiline required />
    <x-scm.field model="quotation.extra" :label="__('Biaya tambahan')" :help="__('Misalnya ongkir atau biaya kemasan. Isi 0 jika tidak ada.')" :live="$goods" inputmode="decimal" required />
    @if($goods)
        <div>
            @if($quotationRegisteredNonPkp === null)
                <label class="scm-check"><input type="checkbox" wire:model.live="quotation.non_pkp"> {{ __('Vendor Non-PKP') }}</label>
                <p class="scm-help">{{ __('Status PKP belum terverifikasi. Periksa penawaran vendor.') }}</p>
            @endif
            @if($nonPkpQuote)
                <div class="scm-field">
                    <label for="quotation-vat-disabled">{{ __('PPN vendor Non-PKP') }}</label>
                    <input id="quotation-vat-disabled" value="0%" disabled>
                    @if($quotationRegisteredNonPkp)<p class="scm-help">{{ __('Sesuai registrasi vendor') }}</p>@endif
                </div>
            @else
                <x-scm.field model="quotation.vat_percent" :label="__('PPN efektif (%)')" inputmode="decimal" :live="true" required
                    :help="__('Barang umum 11% (12% × 11/12). Ubah hanya jika tarif lain sudah dikonfirmasi oleh Finance.')" />
            @endif
        </div>
    @endif
    <x-scm.field model="quotation.notes" :label="__('Catatan / hasil negosiasi')" multiline />
</div>
@foreach($quotation['lines'] as $i => $line)<fieldset class="scm-item"><legend>Item {{ $i+1 }} · {{ $record->items->firstWhere('id', $line['request_item_id'])?->name }}</legend><div class="scm-grid">
    <x-scm.field model="quotation.lines.{{ $i }}.description" :label="__('Spesifikasi ditawarkan')" multiline required />
    <x-scm.field model="quotation.lines.{{ $i }}.quantity" :label="__('Jumlah ditawarkan')" inputmode="decimal" :live="$goods" required />
    <x-scm.field model="quotation.lines.{{ $i }}.unit" :label="__('Satuan ditawarkan')" required />
    <x-scm.field model="quotation.lines.{{ $i }}.price" :label="$goods ? __('Harga satuan sebelum PPN') : __('Harga satuan')" inputmode="decimal" :live="$goods" required />
    <x-scm.field model="quotation.lines.{{ $i }}.discount" :label="__('Diskon per baris')" inputmode="decimal" :live="$goods" required />
    @if($goods)
        <div class="scm-field">
            <label for="quotation-line-tax-{{ $i }}">{{ __('PPN barang') }}</label>
            <input id="quotation-line-tax-{{ $i }}" readonly @disabled($nonPkpQuote) value="{{ isset($quotationPricing['lines'][$i]) ? $quoteMoney($quotationPricing['lines'][$i]['tax_minor']) : '—' }}">
        </div>
    @else
        <x-scm.field model="quotation.lines.{{ $i }}.tax" :label="__('Pajak nominal atas neto baris')" inputmode="decimal" required />
    @endif
</div></fieldset>@endforeach
@if($goods)
    <div role="status" aria-live="polite" wire:key="quotation-totals-{{ $quotationCandidateId }}">
        <div class="scm-grid">
            <div>{{ __('Total sebelum PPN') }}<br><strong>{{ $quotationPricing ? $quoteMoney($quotationPricing['net_minor']) : '—' }}</strong></div>
            <div>{{ __('Total PPN') }}<br><strong>{{ $quotationPricing ? $quoteMoney($quotationPricing['tax_minor']) : '—' }}</strong></div>
            <div>{{ __('Total penawaran') }}<br><strong>{{ $quotationPricing ? $quoteMoney($quotationPricing['header']['total_minor']) : '—' }}</strong></div>
        </div>
        @if($quotationTaxError)
            <p class="scm-error">{{ $quotationTaxError }}</p>
        @elseif(!$quotationPricing)
            <p class="scm-help">{{ __('Isi harga semua barang untuk melihat PPN dan total penawaran.') }}</p>
        @else
            <p class="scm-help">{{ __('Termasuk PPN biaya tambahan sebesar :amount.', ['amount' => $quoteMoney($quotationPricing['header']['extra_tax_minor'])]) }}</p>
        @endif
    </div>
@endif
<x-scm.field model="quotationFiles.{{ $quotationCandidateId }}" :label="__('Dokumen penawaran vendor')" type="file" accept=".pdf,.jpg,.jpeg,.png" :help="__('PDF, JPG, atau PNG. Dokumen disimpan bersama versi penawaran ini.')" />
@if(($quotationFiles[$quotationCandidateId] ?? null) instanceof \Illuminate\Http\UploadedFile)
    <p class="scm-help">{{ __('File dipilih:') }} {{ $quotationFiles[$quotationCandidateId]->getClientOriginalName() }}</p>
@endif
<p class="scm-help" role="status" wire:loading wire:target="quotationFiles.{{ $quotationCandidateId }}">{{ __('Mengunggah dokumen penawaran...') }}</p>
<div class="scm-actions">
    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="quotationFiles.{{ $quotationCandidateId }},saveQuotation">{{ __('Simpan versi penawaran') }}</x-filament::button>
    <button type="button" wire:click="cancelQuotation" wire:loading.attr="disabled" wire:target="quotationFiles.{{ $quotationCandidateId }},saveQuotation">{{ __('Batal mengisi penawaran') }}</button>
</div></form>
