<x-filament-panels::page>
    <div class="scm-workspace">
    <section class="scm-panel scm-vendor-master scm-vendor-registrations ik-list-directory" aria-labelledby="vendor-directory-heading">
            <header class="scm-heading">
                <div>
                    <h2 id="vendor-directory-heading">{{ __('Pendaftaran vendor') }}</h2>
                    <p class="scm-help">{{ __('Pantau pengisian dan periksa kiriman. Profil dan rekening pembayaran dikelola di Master Vendor.') }}</p>
                </div>
                <div class="scm-actions">
                    @if($masterVendorPage)
                        <a href="{{ $masterVendorPage::getUrl(['bagian' => 'vendors']) }}">{{ __('Buka Master Vendor') }}</a>
                    @endif
                    <a href="{{ route('vendor.index') }}" target="_blank" rel="noopener">{{ __('Buka Portal Vendor (tab baru)') }}</a>
                </div>
            </header>

            @if($errors->any())
                <div class="scm-error" role="alert"><h3>{{ __('Periksa akses vendor') }}</h3><ul>@foreach($errors->all() as $error)<li>{{ __($error) }}</li>@endforeach</ul></div>
            @endif

        <div class="scm-grid ik-list-toolbar">
                <x-scm.field model="search" :label="__('Cari nama, email, nomor pendaftaran, atau kode vendor')" type="search" :live="true" maxlength="255" />
                <x-scm.select model="statusFilter" :label="__('Status pendaftaran')" :options="['ready' => __('Siap diperiksa'), ...$statuses]" placeholder="{{ __('Semua status') }}" :live="true" />
                <x-scm.select model="companyFilter" :label="__('Perusahaan tujuan')" :options="$companies" placeholder="{{ __('Semua perusahaan') }}" :live="true" />
            </div>
            <div class="scm-actions">
                <button type="button" wire:click="$set('statusFilter', 'ready')" aria-pressed="{{ $statusFilter === 'ready' ? 'true' : 'false' }}">{{ __('Siap diperiksa') }}</button>
                <button type="button" wire:click="clearFilters">{{ __('Hapus semua filter') }}</button>
            </div>
            <p class="scm-error" role="alert" wire:offline>{{ __('Koneksi terputus. Sambungkan kembali untuk memuat hasil terbaru.') }}</p>
            <div class="scm-help" aria-live="polite">
                <span wire:loading.remove wire:target="search,statusFilter,companyFilter,clearFilters,gotoPage,nextPage,previousPage">{{ __('Jumlah pendaftaran: :count', ['count' => $registrations->total()]) }}</span>
                <span wire:loading wire:target="search,statusFilter,companyFilter,clearFilters,gotoPage,nextPage,previousPage">{{ __('Memuat pendaftaran...') }}</span>
            </div>

            @if($registrations->isNotEmpty())
                <ul class="scm-vendor-list" role="list">
                    @foreach($registrations as $registration)
                        @php
                            $profile = $registration->answers[1] ?? [];
                            $vendor = $registration->vendor;
                            $name = $profile['name'] ?? $vendor?->name ?? __('Nama perusahaan belum diisi');
                            $revoked = $registration->isRevoked();
                            $ready = $registration->isReadyForReview();
                            $expired = ! $revoked && $registration->expires_at->isPast() && $registration->status !== 'accepted';
                            $status = $revoked ? $statuses['revoked'] : ($statuses[$registration->status] ?? $registration->status);
                            if ($expired && $registration->status === 'submitted') {
                                $status = __('Terkirim');
                            }
                            $region = collect([$profile['city'] ?? null, $profile['province'] ?? null, $profile['postcode'] ?? null, $profile['country'] ?? null])->filter()->join(', ');
                            $reviewUrl = route('scm.vendor-review', ['registration' => $registration, 'dari' => 'data-vendor', ...$directoryFilters]);
                        @endphp
                        <li class="scm-registration-entry" wire:key="vendor-registration-{{ $registration->id }}">
                            <div class="scm-vendor-row">
                                <div>
                                    <h3>{{ $name }}</h3>
                                    <p class="scm-help">Form #{{ $registration->id }} · {{ $companies[$registration->company] ?? $registration->company }}@if($vendor) · {{ $vendor->code }}@endif</p>
                                </div>
                                <div>
                                    <p><strong>{{ $status }}</strong>@if($expired)<span> {{ __('· Akses kedaluwarsa') }}</span>@endif</p>
                                    <p class="scm-help">{{ __('Diperbarui') }} {{ $registration->updated_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
                                </div>
                                <div class="scm-actions scm-vendor-row-actions">
                                    @if($ready)
                                        <x-filament::button tag="a" :href="$reviewUrl" :aria-label="__('Periksa kiriman').' '.$name">{{ __('Periksa kiriman') }}</x-filament::button>
                                    @else
                                        <a href="{{ $reviewUrl }}" aria-label="{{ __('Lihat data') }} {{ $name }}">{{ __('Lihat data') }}</a>
                                    @endif
                                    @if($masterVendorPage && $vendor && ! $vendor->archived_at)
                                        <a href="{{ $masterVendorPage::getUrl(['bagian' => 'vendors', 'vendor' => $vendor->id]) }}" aria-label="{{ __('Buka Master Vendor untuk :name', ['name' => $name]) }}">{{ __('Buka profil master') }}</a>
                                    @endif
                                </div>
                            </div>

                            @if($expired)
                                <p class="scm-help">{{ $registration->portal_access_id ? __('Vendor perlu membuka kembali formulir melalui Portal Vendor dengan Vendor ID.') : __('SCM perlu membuat undangan baru melalui Master Vendor.') }}</p>
                            @endif

                            <details wire:ignore.self>
                                <summary>{{ __('Rincian pendaftaran') }}<span class="scm-sheet-sr"> {{ $name }}</span></summary>
                                <div class="scm-registration-details">
                                    <dl class="scm-details">
                                        <div><dt>{{ __('Kode Master Vendor') }}</dt><dd>{{ $vendor?->code ?? __('Belum terbit; menunggu penerimaan SCM.') }}</dd></div>
                                        <div><dt>{{ __('Asal pendaftaran') }}</dt><dd>{{ $registration->portal_access_id ? __('Portal Vendor') : __('Undangan SCM') }}</dd></div>
                                        <div><dt>{{ __('Kontak perusahaan') }}</dt><dd>{{ $profile['email'] ?? __('Email belum diisi') }}<br>{{ $profile['phone'] ?? __('Telepon belum diisi') }}</dd></div>
                                        <div><dt>{{ __('Wilayah') }}</dt><dd>{{ $region ?: __('Wilayah belum diisi') }}</dd></div>
                                        <div><dt>{{ __('Kontak PIC') }}</dt><dd>{{ $profile['pic_name'] ?? __('Nama PIC belum diisi') }}@if(filled($profile['pic_phone'] ?? null))<br>{{ $profile['pic_phone'] }}@endif</dd></div>
                                        <div><dt>{{ __('Isian tersimpan') }}</dt><dd>{{ __(':count dari 5 bagian · :files unggahan', ['count' => count($registration->answers ?? []), 'files' => $registration->files_count]) }}</dd></div>
                                    </dl>
                                    @if($revoked)
                                        <p>{{ __('Jawaban dan lampiran tersedia melalui Lihat data.') }}</p>
                                    @elseif($registration->status === 'correction' && $registration->review_notes)
                                        <p><strong>{{ __('Catatan SCM:') }}</strong> {{ $registration->review_notes }}</p>
                                    @elseif($registration->status === 'draft')
                                        <p>{{ __('Vendor melengkapi isian dan mengirim formulir dari Bagian 5 di Portal Vendor.') }}</p>
                                    @endif

                                    @if($canManageVendorId && $registration->portalAccess && ! $revoked)
                                        @if($registration->portalAccess->access_code)
                                            <form method="post" action="{{ route('vendor.resume') }}" class="scm-item">
                                                @csrf
                                                <div class="scm-field">
                                                    <label for="vendor-access-{{ $registration->id }}">Vendor ID Portal</label>
                                                    <textarea id="vendor-access-{{ $registration->id }}" name="access_code" rows="2" readonly autocomplete="off" spellcheck="false" x-on:click="$el.select()" aria-describedby="vendor-access-help-{{ $registration->id }}">{{ $registration->portalAccess->access_code }}</textarea>
                                                </div>
                                                <p id="vendor-access-help-{{ $registration->id }}" class="scm-help">{{ __('Klik ID untuk memilih teks. Bagikan hanya kepada pengelola data vendor.') }}</p>
                                                <div class="scm-actions"><button type="submit">{{ match($registration->status) { 'draft', 'correction' => __('Lengkapi dan kirim formulir'), 'accepted' => __('Buat draft pembaruan'), default => __('Lihat formulir terkirim') } }}</button></div>
                                            </form>
                                        @else
                                            <p class="scm-help">{{ __('Vendor ID lama tidak dapat ditampilkan. ID pengganti membuka kembali data yang sudah tersimpan.') }}</p>
                                            <div class="scm-actions"><button type="button" wire:click="reissueVendorId({{ $registration->id }}, {{ $registration->version }})" wire:confirm="{{ __('Terbitkan Vendor ID pengganti untuk :name? ID dan tautan lama akan berhenti berlaku.', ['name' => $name]) }}" wire:loading.attr="disabled" wire:target="reissueVendorId">{{ __('Terbitkan Vendor ID pengganti') }}</button></div>
                                        @endif
                                    @endif
                                </div>
                            </details>
                        </li>
                    @endforeach
                </ul>
            @else
                <p role="status">{{ __('Belum ada pendaftaran vendor sesuai pencarian. Ubah kata kunci atau hapus filter untuk melihat semua pendaftaran.') }}</p>
            @endif
            {{ $registrations->links() }}
        </section>
    </div>
</x-filament-panels::page>
