@php($providerTypes = ['barang' => __('Barang'), 'jasa' => __('Jasa'), 'keduanya' => __('Barang dan jasa')])
@if($vendorEditorOpen)
    @php($currentVendor = $vendorId ? $vendors->firstWhere('id', $vendorId) : null)
    <section class="scm-panel scm-vendor-master" wire:key="vendor-editor-{{ $vendorId }}" aria-labelledby="scm-vendor-profile-heading">
        <header class="scm-heading">
            <div>
                <h2 id="scm-vendor-profile-heading" tabindex="-1">{{ $currentVendor?->name ?? __('Vendor baru') }}</h2>
                @if($currentVendor)
                    <p class="scm-help">{{ $currentVendor->code }} · {{ $currentVendor->is_active ? __('Aktif') : __('Nonaktif') }}</p>
                @endif
            </div>
            <div class="scm-actions">
                <a href="#scm-vendor-bank_account_number">{{ __('Ke rekening pembayaran') }}</a>
                <button type="button" wire:click="closeVendorEditor" wire:loading.attr="disabled" wire:target="saveVendor,closeVendorEditor">{{ __('Kembali ke daftar vendor') }}</button>
            </div>
        </header>
        @if($duplicateVendors->isNotEmpty())
            <p class="scm-error" role="status">{{ __('Periksa kandidat duplikat sebelum menyimpan:') }} {{ $duplicateVendors->join(', ') }}.</p>
        @endif

        <form class="scm-vendor-form" wire:submit="saveVendor">
            <fieldset class="scm-vendor-group scm-vendor-company" wire:loading.attr="disabled" wire:target="saveVendor">
                <legend>{{ __('Perusahaan') }}</legend>
                <div class="scm-vendor-fields">
                    <x-scm.field model="vendor.name" :label="__('Nama perusahaan')" :blur="true" required />
                    <x-scm.field model="vendor.code" :label="__('Kode unik vendor')" required />
                    <x-scm.select model="vendor.provider_type" :label="__('Jenis penyedia')" :options="$providerTypes" required />
                    <x-scm.field model="vendor.business_category" :label="__('Kategori usaha')" />
                    <x-scm.field model="vendor.phone" :label="__('Telepon perusahaan')" />
                    <x-scm.field model="vendor.email" :label="__('Email perusahaan')" type="email" :blur="true" />
                    <div class="scm-vendor-wide"><x-scm.field model="vendor.address" :label="__('Alamat')" multiline /></div>
                    <div class="scm-vendor-wide"><x-scm.check model="vendor.is_active" :label="__('Vendor aktif')" /></div>
                </div>
            </fieldset>
            <fieldset class="scm-vendor-group" wire:loading.attr="disabled" wire:target="saveVendor">
                <legend>{{ __('Rekening pembayaran') }}</legend>
                <p class="scm-help">{{ __('Finance menggunakan data ini di Pembayaran PO.') }}</p>
                <div class="scm-vendor-fields">
                    <x-scm.field model="vendor.bank_name" :label="__('Nama bank')" />
                    <x-scm.field model="vendor.bank_account_number" :label="__('Nomor rekening')" maxlength="100" />
                    <div class="scm-vendor-wide"><x-scm.field model="vendor.bank_account_name" :label="__('Nama pemilik rekening')" /></div>
                </div>
            </fieldset>
            <fieldset class="scm-vendor-group" wire:loading.attr="disabled" wire:target="saveVendor">
                <legend>{{ __('Kontak PIC dan catatan') }}</legend>
                <div class="scm-vendor-fields">
                    <x-scm.field model="vendor.pic_name" :label="__('Nama PIC')" />
                    <x-scm.field model="vendor.pic_position" :label="__('Jabatan PIC')" />
                    <x-scm.field model="vendor.pic_phone" :label="__('HP / WhatsApp PIC')" />
                    <x-scm.field model="vendor.pic_email" label="Email PIC" type="email" />
                    <div class="scm-vendor-wide"><x-scm.field model="vendor.notes" :label="__('Catatan vendor')" multiline /></div>
                </div>
            </fieldset>
            <div class="scm-actions">
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveVendor,closeVendorEditor">{{ __('Simpan profil vendor') }}</x-filament::button>
                <span class="scm-help" role="status" wire:loading wire:target="saveVendor">{{ __('Menyimpan profil vendor...') }}</span>
            </div>
        </form>
    </section>
@else
    <section class="scm-panel scm-vendor-master ik-list-directory" wire:key="vendor-directory" aria-labelledby="scm-vendor-directory-heading">
        <header class="scm-heading">
            <div>
                <h2 id="scm-vendor-directory-heading">{{ __('Daftar vendor') }}</h2>
                <p class="scm-help">{{ __('Kelola profil, rekening pembayaran, dan dokumen vendor.') }}</p>
            </div>
            <div class="scm-actions">
                <a href="{{ \App\Filament\Pages\ScmVendorRegistrations::getUrl() }}">{{ __('Lihat pendaftaran di Data Vendor') }}</a>
                <x-filament::button type="button" wire:click="newVendor" wire:loading.attr="disabled" wire:target="newVendor,editVendor">{{ __('Buat vendor baru') }}</x-filament::button>
            </div>
        </header>
        <div class="scm-vendor-search ik-list-toolbar">
            <x-scm.field model="vendorSearch" :label="__('Cari kode atau nama vendor')" type="search" :live="true" />
        </div>
        <div aria-live="polite" class="scm-help">
            <span wire:loading.remove wire:target="vendorSearch">{{ __('Jumlah vendor: :count', ['count' => $vendorRows->total()]) }}</span>
            <span wire:loading wire:target="vendorSearch">{{ __('Mencari vendor...') }}</span>
        </div>
        @if($vendorRows->isNotEmpty())
            <ul class="scm-vendor-list" role="list">
                @foreach($vendorRows as $v)
                    <li class="scm-vendor-row" wire:key="master-vendor-{{ $v->id }}">
                        <div>
                            <h3>{{ $v->name }}</h3>
                            <p class="scm-help">{{ $v->code }} · {{ $providerTypes[$v->provider_type] ?? $v->provider_type }} · {{ $v->is_active ? __('Aktif') : __('Nonaktif') }}</p>
                        </div>
                        <dl class="scm-vendor-meta">
                            <div><dt>PIC</dt><dd>{{ $v->pic_name ?: __('Belum diisi') }}</dd></div>
                            <div><dt>{{ __('Rekening') }}</dt><dd>{{ filled($v->bank_name) && filled($v->bank_account_number) && filled($v->bank_account_name) ? __('Lengkap') : __('Belum lengkap') }}</dd></div>
                        </dl>
                        <div class="scm-actions scm-vendor-row-actions">
                            <button type="button" wire:click="editVendor({{ $v->id }})" wire:loading.attr="disabled" wire:target="editVendor,newVendor,deleteVendor" aria-label="Edit vendor {{ $v->code }}">{{ __('Edit profil') }}</button>
                            <button type="button" wire:click="deleteVendor({{ $v->id }}, {{ $v->version }})" wire:confirm="{{ __('Hapus vendor :code dari daftar master? Riwayat pengadaan dan dokumennya tetap tersimpan.', ['code' => $v->code]) }}" wire:loading.attr="disabled" wire:target="editVendor,newVendor,deleteVendor" aria-label="{{ __('Hapus vendor :code', ['code' => $v->code]) }}">{{ __('Hapus') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
            {{ $vendorRows->links() }}
        @else
            <p>{{ filled($vendorSearch) ? __('Vendor tidak ditemukan. Coba kata kunci lain.') : __('Belum ada vendor di master. Buat profil baru atau periksa pendaftaran di bawah.') }}</p>
        @endif
    </section>
@endif
@if($vendorId)
<section class="scm-panel"><h2>{{ __('Form 005 yang diisi vendor ·') }} {{ $vendor['name'] }}</h2>
    <p>{{ __('Vendor mengisi lima bagian melalui halaman terpisah dari panel IK WorkDesk. Tautan berlaku 30 hari dan hanya membuka kiriman vendor ini. Membuat tautan baru mencabut undangan sebelumnya yang belum diterima dan membuat formulir baru; isian lama tetap disimpan dalam riwayat. SCM memeriksa kiriman sebelum profil dan dokumen masuk master.') }}</p>
    <form wire:submit="inviteVendor"><div class="scm-grid">
        <x-scm.select model="portalInvitation.company" :label="__('Perusahaan tujuan')" :options="['KPMOG'=>'KPMOG','APCA'=>'APCA']" required />
        <x-scm.check model="portalInvitation.is_construction" :label="__('Transaksi ini bersifat konstruksi')" />
        <x-scm.field model="portalInvitation.amount" :label="__('Nilai transaksi IDR (wajib jika konstruksi)')" inputmode="decimal" :help="__('Tanpa pemisah ribuan. Dokumen 7 dan 10 wajib jika di atas Rp100 juta dan durasi lebih dari 3 bulan.')" />
        <x-scm.field model="portalInvitation.duration_months" :label="__('Durasi kontrak dalam bulan (wajib jika konstruksi)')" type="number" min="1" max="1200" />
    </div><button type="submit" wire:loading.attr="disabled" wire:target="inviteVendor">{{ __('Buat tautan undangan Form 005') }}</button></form>
    @if($vendorPortalUrl)<div class="scm-field"><label for="vendor-portal-link">Tautan untuk vendor (salin dan kirim melalui saluran Anda)</label><textarea id="vendor-portal-link" rows="3" readonly>{{ $vendorPortalUrl }}</textarea></div>@endif
    @forelse($vendorRegistrations as $registration)<p>Form #{{ $registration->id }} · {{ ['draft'=>__('Sedang diisi vendor'),'submitted'=>__('Menunggu pemeriksaan SCM'),'correction'=>__('Perlu perbaikan'),'accepted'=>__('Diterima SCM')][$registration->status] }} · <strong>{{ $registration->revoked_at ? __('Tautan dicabut') : ($registration->expires_at->isPast() ? __('Tautan kedaluwarsa') : __('Tautan aktif')) }}</strong> {{ __('· Berlaku sampai') }} {{ $registration->expires_at->format('d/m/Y H:i') }} <a href="{{ route('scm.vendor-review', $registration) }}">{{ __('Periksa Form 005 #') }}{{ $registration->id }}</a></p>@empty<p>{{ __('Belum ada undangan Form 005 untuk vendor ini.') }}</p>@endforelse
</section>
@endif
@if(! $vendorEditorOpen)
    <details class="scm-panel scm-vendor-portal" wire:key="vendor-portal-tools" wire:ignore.self>
        <summary>{{ __('Kiriman Form 005 menunggu pemeriksaan (') }}{{ $pendingRegistrations->total() }})</summary>
        <div class="scm-vendor-portal-body">
            <p>{{ __('Vendor baru dapat mendaftar melalui portal. Periksa kiriman Form 005 sebelum menerima profil dan dokumen ke master.') }}</p>
            <div class="scm-actions"><a href="{{ route('vendor.index') }}" target="_blank" rel="noopener">{{ __('Buka Portal Vendor (tab baru)') }}</a></div>
            <div class="scm-field">
                <label for="public-vendor-url">{{ __('Alamat Portal Vendor') }}</label>
                <input id="public-vendor-url" value="{{ route('vendor.index') }}" readonly>
            </div>
            @forelse($pendingRegistrations as $registration)
                <article class="scm-item" wire:key="pending-vendor-form-{{ $registration->id }}">
                    <h3>{{ $registration->vendor?->code ?? 'Pendaftaran baru' }} · {{ $registration->vendor?->name ?? ($registration->answers[1]['name'] ?? 'Vendor') }}</h3>
                    <p>Form #{{ $registration->id }} · Dikirim {{ $registration->submitted_at?->format('d/m/Y H:i') }}</p>
                    @if($registration->expires_at->isPast())
                        <p>{{ __('Akses formulir kedaluwarsa.') }} {{ $registration->portal_access_id ? __('Vendor dapat membuka kembali formulir dengan Vendor ID.') : __('Buat undangan baru agar vendor bisa mengirim ulang.') }}</p>
                    @endif
                    <div class="scm-actions">
                        <a href="{{ route('scm.vendor-review', $registration) }}">{{ __('Periksa kiriman #') }}{{ $registration->id }}</a>
                        @if($registration->expires_at->isPast() && $registration->vendor_id)
                            <button type="button" wire:click="editVendor({{ $registration->vendor_id }})">{{ __('Buka vendor') }} {{ $registration->vendor->code }}</button>
                        @endif
                    </div>
                </article>
            @empty
                <p>{{ __('Belum ada kiriman yang menunggu pemeriksaan SCM.') }}</p>
            @endforelse
            {{ $pendingRegistrations->links() }}
        </div>
    </details>
@endif
<section class="scm-panel"><h2>{{ __('Daftar versi dokumen vendor') }}</h2><p>{{ __('Unggah versi baru untuk memperbarui dokumen. File dan referensi versi lama tetap disimpan. Nomor dokumen disimpan sebagai teks.') }}</p>
    <x-scm.select model="documentVendorFilter" :label="__('Tampilkan riwayat dokumen vendor')" placeholder="{{ __('Semua vendor') }}" :options="$vendors->pluck('name','id')" :live="true" :help="__('Filter riwayat tidak mengubah vendor tujuan unggahan.')" />
    <form wire:submit="saveDocument"><fieldset wire:loading.attr="disabled" wire:target="saveDocument"><legend>{{ __('Dokumen yang diterima SCM') }}</legend><div class="scm-grid">
        <x-scm.select model="document.vendor_id" :label="__('Vendor dokumen')" :options="$vendors->pluck('name','id')" required /><x-scm.select model="document.document_type_id" :label="__('Jenis dokumen')" :options="$types->where('is_active',true)->pluck('name','id')" required /><x-scm.field model="document.number" :label="__('Nomor dokumen')" required /><x-scm.field model="document.title" :label="__('Judul dokumen')" required />
        <x-scm.field model="document.issued_at" :label="__('Tanggal terbit')" type="date" /><x-scm.field model="document.expires_at" :label="__('Tanggal kedaluwarsa')" type="date" :help="__('Isi hanya untuk jenis dokumen yang menggunakan kedaluwarsa.')" /><x-scm.field model="document.notes" :label="__('Catatan dokumen')" multiline /><x-scm.field model="documentFile" :label="__('File legalitas PDF/JPG/PNG')" type="file" accept=".pdf,.jpg,.jpeg,.png" required :help="__('Batas :size MB per file.', ['size' => number_format(config('scm.upload_max_kb') / 1024, 0)])" />
    </div></fieldset><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveDocument,documentFile">{{ __('Simpan versi dokumen baru') }}</x-filament::button></form>
    <div class="scm-scroll" role="region" aria-label="{{ __('Riwayat versi dokumen') }}" tabindex="0"><table><thead><tr><th>Vendor</th><th>{{ __('Dokumen') }}</th><th>{{ __('Versi') }}</th><th>{{ __('Masa berlaku') }}</th><th>{{ __('File privat') }}</th></tr></thead><tbody>
    @forelse($documentRows as $doc)<tr><td>{{ $doc->vendor->name }}</td><td>{{ $doc->documentType->name }} · {{ $doc->number }}<br>{{ $doc->title }}</td><td>{{ $doc->version }}</td><td>{{ $doc->expires_at?->format('d/m/Y') ?? 'Tanpa tanggal kedaluwarsa' }}@if($doc->expires_at?->lt(today()))<strong>{{ __('Kedaluwarsa') }}</strong>@endif</td><td>@foreach($doc->attachments as $file)<a href="{{ route('scm.download',$file) }}">{{ __('Unduh') }} {{ $file->original_name }}</a>@endforeach</td></tr>@empty<tr><td colspan="5">{{ __('Belum ada dokumen sesuai filter vendor. Pilih vendor lain atau unggah dokumen untuk vendor tujuan.') }}</td></tr>@endforelse
    </tbody></table></div>{{ $documentRows->links() }}
</section>
