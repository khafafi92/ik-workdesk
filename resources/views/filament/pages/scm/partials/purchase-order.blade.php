@php
    $poApproved = $record->cbe && app(\App\Services\Scm\PurchaseOrders::class)->approved($record->cbe);
    $poCanEdit = $poApproved && app(\App\Services\Scm\PurchaseOrders::class)->legalComplete($record, $record->cbe);
    $poOrder = $record->purchaseOrder;
    $poSigned = $poOrder?->isSigned() ?? false;
    $poLockedByReceipt = $poOrder && (($record->kind === 'SR' && $poOrder->serviceReceipts()->exists()) || $poOrder->receipts()->exists());
    $poLockedByPayment = $poOrder && $poOrder->payments()->exists();
@endphp

<div class="scm-po-panel">
    <div>
        <h3>Purchase Order</h3>
        <p>PO menggunakan vendor, barang, dan nilai dari CBE yang disetujui. Nomor PO diisi manual oleh petugas.</p>
    </div>
    @if (!$record->cbe || ! $poApproved)
        <p role="status">PO dapat dibuat setelah seluruh persetujuan CBE, termasuk Approved By, selesai.</p>
    @elseif (! $poCanEdit && ! $poOrder)
        <p role="status">Selesaikan legalitas vendor terpilih melalui tombol Selesaikan pengadaan pada tab Legalitas sebelum membuat PO.</p>
    @else
        @if ($poLockedByReceipt)
            <p role="status">PO terkunci karena penerimaan {{ $record->kind === 'SR' ? 'jasa' : 'barang' }} sudah tercatat.</p>
        @elseif ($poSigned)
            <p role="status">PO terkunci karena scan tanda tangan basah sudah diunggah. Finance dapat memproses pembayaran berdasarkan dokumen ini.</p>
        @elseif ($poCanEdit)
            <p>Vendor terpilih: <strong>{{ $selectedQuote['vendor']['name'] ?? '-' }}</strong> · Quotation: {{ $selectedQuote['number'] ?? '-' }} · CBE: {{ $record->cbe->number }}</p>
            <form wire:submit="savePurchaseOrder" class="scm-po-form">
                <div class="scm-grid">
                    <x-scm.field model="purchaseOrderForm.number" label="Nomor Purchase Order" required help="Isi nomor PO secara manual sesuai penomoran perusahaan." />
                    <x-scm.field model="purchaseOrderForm.issued_at" label="Tanggal PO" type="date" required />
                    <x-scm.field model="purchaseOrderForm.supplier_address" label="Alamat pemasok" multiline />
                    <x-scm.field model="purchaseOrderForm.order_contact" label="Kontak pesanan" />
                    <x-scm.field model="purchaseOrderForm.delivery_terms" label="Tujuan / syarat pengiriman" multiline required />
                    <x-scm.field model="purchaseOrderForm.delivery_time" label="Waktu pengiriman" required />
                    <x-scm.field model="purchaseOrderForm.payment_terms" label="Syarat pembayaran" multiline required />
                    <x-scm.field model="purchaseOrderForm.notes" label="Catatan PO" multiline />
                </div>
                <div class="scm-actions"><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="savePurchaseOrder">Simpan draft PO</x-filament::button></div>
                <p class="scm-help">Harga, diskon, biaya tambahan, dan PPN mengikuti snapshot CBE final. Cetak PO untuk tanda tangan basah lalu unggah hasilnya di bawah.</p>
            </form>
        @endif

        @if ($poOrder)
            <section class="scm-doc-card" aria-label="Dokumen Purchase Order">
                <div class="scm-doc-links">
                    <a href="{{ route('scm.purchase-order-print', $poOrder) }}" target="_blank" rel="noopener">Buka PO untuk cetak / simpan PDF</a>
                    @if ($poSigned)
                        <a href="{{ route('scm.purchase-order-signed', $poOrder) }}">Unduh scan PO bertanda tangan ({{ $poOrder->signed_name }})</a>
                    @endif
                </div>
                @if ($poSigned)
                    <p role="status">Scan PO bertanda tangan basah diunggah oleh {{ $poOrder->signedBy?->name ?? 'petugas' }} pada {{ $poOrder->signed_at?->format('d/m/Y H:i') }}.</p>
                @else
                    <p role="status">Menunggu unggah scan PO bertanda tangan basah. Finance belum dapat menjadwalkan atau mencatat pembayaran sebelum dokumen ini diunggah.</p>
                @endif
                @if ($poCanEdit && $poOrder->status !== 'cancelled' && ! $poLockedByReceipt && ! $poLockedByPayment)
                    <form wire:submit="uploadSignedPurchaseOrder" class="scm-result-subcard">
                        <h3>{{ $poSigned ? 'Ganti scan PO bertanda tangan basah' : 'Unggah scan PO bertanda tangan basah' }} ({{ $poOrder->number }})</h3>
                        <div class="scm-grid">
                            <x-scm.field model="signedPoFile" label="File scan PO bertanda tangan (PDF/JPG/PNG)" type="file" required accept=".pdf,.jpg,.jpeg,.png" help="Maksimal 10 MB. Setelah diunggah, draft PO terkunci dan PO siap diproses oleh Finance." />
                        </div>
                        <div class="scm-actions"><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="uploadSignedPurchaseOrder,signedPoFile">{{ $poSigned ? 'Perbarui scan PO' : 'Unggah scan PO TTD basah' }}</x-filament::button></div>
                    </form>
                @endif
            </section>
            @include('scm.partials.purchase-order-sheet', ['order' => $poOrder])
        @endif
    @endif
</div>
