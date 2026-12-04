<x-filament-panels::page>
<div class="scm-workspace" x-on:scm-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus())"
    @if($requestKind && $section === 'mine' && !$editing && !$choosingCompany && (!$record || !in_array($record->status, ['draft', 'completed'], true))) wire:poll.10s.visible="refreshProgress" @endif>
    @if($isSuperuser)<p class="scm-help">{{ __('Akses superuser: seluruh pengguna dan departemen. Tanda tangan dan riwayat tindakan memakai identitas :name.', ['name' => auth()->user()->name]) }}</p>@endif
    @if($isScm || $configure)<nav class="scm-actions ik-list-tabs" aria-label="{{ __('Bagian pengadaan') }}">
        @foreach([($requestKind ? 'mine' : 'queue') => ($requestKind ?? 'Permintaan'), 'vendors' => 'Master Vendor', 'settings' => 'Pengaturan'] as $key => $label)
            @if((in_array($key, ['mine', 'queue', 'vendors']) && $isScm) || ($key === 'settings' && ($configure || $configureTravel)))
            <button type="button" wire:click="switchSection('{{ $key }}')" @if($section === $key) aria-current="page" @endif>{{ __($label) }}</button>
            @endif
        @endforeach
    </nav>@endif
    <p role="status" wire:loading.delay wire:target.except="refreshProgress">{{ __('Memuat atau menyimpan data pengadaan. Mohon tunggu...') }}</p>
    @if($errors->any())<div class="scm-error" role="alert"><h2>{{ __('Periksa data berikut') }}</h2><ul>@foreach($errors->all() as $error)<li>{{ __($error) }}</li>@endforeach</ul></div>@endif

    @if(in_array($section, ['mine', 'queue']))
        @if(!$editing && !$choosingCompany && !$record)
        <section class="scm-panel" aria-label="{{ __('Ringkasan pengadaan sesuai akses') }}">
            <h2>{{ __('Progres pengadaan') }}</h2>
            <dl class="scm-summary">@foreach($statusOptions as $key => $label)<div><dt>{{ $label }}</dt><dd>{{ $summary[$key] ?? 0 }}</dd></div>@endforeach</dl>
            @if($isScm)<p>Dokumen wajib yang belum lengkap pada pengadaan aktif sesuai akses: <strong>{{ $missingDocuments }}</strong>.</p>@endif
        </section>
        @endif
        @if(!$selected && !$editing && !$choosingCompany)
        <section class="scm-panel ik-list-section">
            <header class="scm-heading"><h2>{{ $requestKind ?? __('Daftar permintaan') }}</h2>@if($canRequest)<x-filament::button wire:click="chooseCompany">{{ __('Buat :kind', ['kind' => $requestKind]) }}</x-filament::button>@endif</header>
            @if($requestKind)<p class="scm-help">{{ __('Ajukan PR/SR dari menu Permintaan. Setelah disetujui, HO diproses Purchasing Officer dan Project diproses SCM sesuai entitas.') }}</p>
            @else<p class="scm-help">{{ $processorLabel === 'SCM' ? 'Antrean Project sesuai entitas dan akses departemen Anda.' : 'Antrean HO KPMOG/APCA sesuai akses departemen Anda.' }} Pengajuan PR/SR tetap dibuat melalui menu Permintaan.</p>@endif
            <div class="scm-grid ik-list-toolbar">
                <x-scm.field model="search" :label="__('Cari nomor atau judul')" type="search" :live="true" />
                <x-scm.select model="statusFilter" :label="__('Status')" :options="$statusOptions" :live="true" />
                @if(!$requestKind)<x-scm.select model="kindFilter" :label="__('Jenis')" :options="['PR' => 'PR', 'SR' => 'SR']" :live="true" />@endif
                <x-scm.select model="companyFilter" :label="__('Entitas')" :options="['KPMOG' => 'KPMOG', 'APCA' => 'APCA']" :live="true" />
                @if($requestKind)<x-scm.select model="needTypeFilter" :label="__('Jenis kebutuhan')" :options="['HO' => 'HO', 'PROJECT' => 'Project']" :live="true" />@endif
                <x-scm.select model="departmentFilter" :label="__('Departemen')" :options="$departments" :live="true" />
                @if($isScm)<x-scm.select model="picFilter" :label="__('PIC :team', ['team' => __($processorLabel)])" :options="$pics" :live="true" />@endif
                <x-scm.field model="dateFrom" :label="__('Dari tanggal')" type="date" :live="true" />
                <x-scm.field model="dateUntil" :label="__('Sampai tanggal')" type="date" :live="true" />
                <button type="button" wire:click="clearFilters">{{ __('Hapus semua filter') }}</button>
                @if($requestKind)
                    <x-document-list-export :total="$records->total()" :can-export="$canExportDocuments" />
                @endif
            </div>
            <div class="scm-scroll ik-list-table" role="region" aria-label="{{ __('Daftar permintaan') }}" tabindex="0">
                <table>
                    <thead><tr>
                        <th scope="col">{{ __('Permintaan') }}</th>
                        <th scope="col">{{ __('Entitas dan kebutuhan') }}</th>
                        <th scope="col">{{ __('Departemen') }}</th>
                        <th scope="col">{{ __('Tanggal') }}</th>
                        <th scope="col">{{ __('Tahap') }}</th>
                        <th scope="col">{{ __('Tindak lanjut') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach($records as $r)
                            @php
                                $processor = __($r->need_type === 'HO' ? 'Purchasing Officer' : 'SCM');
                            @endphp
                            <tr wire:key="procurement-list-{{ $r->id }}">
                                <td><span class="ik-board-task-no">{{ $r->number }}</span> {{ $r->title }}</td>
                                <td>{{ $r->company }} / {{ $r->need_type === 'HO' ? 'HO' : 'Project' }}<br>{{ __('Penangan: :team', ['team' => $processor]) }}</td>
                                <td>{{ $r->department->name }}</td>
                                <td>{{ $r->date->format('d/m/Y') }}</td>
                                <x-scm.request-status-cell :status="$r->status">
                                    {{ match ($r->status) {
                                        'submitted' => __('Menunggu penerimaan :team', ['team' => $processor]),
                                        'sourcing' => __('Diterima :team', ['team' => $processor]),
                                        default => $statuses[$r->status],
                                    } }}
                                </x-scm.request-status-cell>
                                <td><button type="button" wire:click="open({{ $r->id }})">{{ __('Buka permintaan') }}</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if($records->isEmpty())
                    <p class="ik-list-empty">{{ __('Belum ada permintaan sesuai filter.') }} @if($canRequest){{ __('Gunakan Buat :kind untuk mengajukan permintaan.', ['kind' => $requestKind]) }}@else{{ __('Permintaan yang dikirim dan sesuai akses departemen akan tampil di sini.') }}@endif</p>
                @endif
            </div>
            {{ $records->links() }}
        </section>
        @endif

        @if($choosingCompany && $canRequest)
        <section class="scm-panel" aria-label="{{ __('Pilih perusahaan untuk :kind', ['kind' => $requestKind]) }}">
            <h2>{{ __('Buat :kind untuk perusahaan', ['kind' => $requestKind]) }}</h2>
            <x-scm.select model="newRequestNeedType" :label="__('Jenis kebutuhan')" :options="array_map('__', \App\Services\Scm\ApprovalPolicies::NEED_TYPES)" :live="true" required />
            @if($newRequestNeedType === 'PROJECT')
                <x-scm.select model="newProjectNumberingId" :label="__('Master kode Project')" :options="$projectNumberingOptions" :live="true" required />
                @if(!$projectNumberingOptions)<p role="alert">{{ __('Master nomor Project aktif belum tersedia. Minta pengelola SCM menambahkannya di menu Nomor PR/SR.') }}</p>@endif
            @endif
            <p>{{ __('Pilih jenis kebutuhan dan perusahaan. Untuk Project, pilih master kode sebelum nomor diterbitkan.') }}</p>
            <div class="scm-actions">
                @foreach(['KPMOG', 'APCA'] as $company)
                <button type="button" wire:click="newDraft('{{ $company }}')" wire:loading.attr="disabled" wire:target="newDraft" @disabled(blank($newRequestNeedType) || ($newRequestNeedType === 'PROJECT' && blank($newProjectNumberingId)))>{{ $company }}</button>
                @endforeach
                <button type="button" wire:click="switchSection('mine')">{{ __('Batal') }}</button>
            </div>
        </section>
        @elseif($editing)
        <form class="scm-sheet-editor" wire:submit="saveDraft">
            <p>{{ __('Perusahaan') }}: <strong>{{ $draft['company'] ?? 'APCA' }}</strong>. {{ __('Untuk perusahaan lain, kembali ke daftar dan buat :kind baru.', ['kind' => $requestKind]) }}</p>
            @if($canChooseRequester && $requestKind === 'PR')<p class="scm-help">{{ __('Superuser dapat memilih Requestor dan seluruh departemen. Jika menandatangani atau mengajukan atas nama pemohon, akun pelaksana tetap tercatat pada riwayat.') }}</p>@endif
            @include('filament.pages.scm.partials.request-routing', ['routingEditing' => true])
            <fieldset class="scm-sheet-inputs" wire:loading.attr="disabled" wire:target="saveDraft,signPrepared"><legend class="scm-sheet-sr">{{ __('Form :kind', ['kind' => $requestKind]) }}</legend>
                @include('filament.pages.scm.partials.request-sheet', ['sheetEditing' => true])
            </fieldset>
            <div class="scm-actions"><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveDraft,signPrepared">{{ __('Simpan draft') }}</x-filament::button><button type="button" wire:click="switchSection('mine')">{{ __('Kembali ke daftar') }}</button></div>
            <p class="scm-help">{{ __('Nomor tetap sama sejak draft. Lengkapi isi dan lampiran, pilih alur persetujuan, lalu tanda tangani Requested by. Seluruh persetujuan harus selesai sebelum masuk antrean pengadaan.') }}</p>
        </form>
        @elseif($record)
        <section class="{{ $tab === 'request' ? 'scm-request-view' : 'scm-panel' }}"><header class="scm-heading"><div>@if($tab !== 'request')<h2>{{ $record->number }}</h2>@endif<p>{{ $record->title }} · <span role="status">{{ $recordStatus }}</span></p></div><button type="button" wire:click="switchSection('{{ $section === 'queue' ? 'queue' : 'mine' }}')">{{ __('Kembali ke daftar') }}</button></header>
            @if($canManage)<nav class="scm-actions" aria-label="{{ __('Rincian pengadaan') }}">@foreach(['request' => 'Permintaan', 'quotes' => 'Vendor & penawaran', 'cbe' => 'CBE', 'po' => 'Purchase Order', 'legal' => 'Legalitas', 'history' => 'Riwayat'] as $key => $label)
            @if($key === 'request' || $canManage)<button type="button" wire:click="showTab('{{ $key }}')" @if($tab === $key) aria-current="page" @endif>{{ __($label) }}</button>@endif
            @endforeach</nav>@endif
            @if($canManage)
                @include('filament.pages.scm.partials.next-action')
            @endif
            @if($tab === 'request')
                @if($record->kind === 'PR' && $record->company === 'APCA'
                    && \App\Services\Scm\Access::authors(auth()->user(), $record)
                    && \Illuminate\Support\Facades\Schema::hasColumn('finance_requests', 'procurement_id')
                    && (\App\Services\Finance\Requests::canOpen(auth()->user(), 'payment', 'APCA')
                        || \App\Services\Finance\Requests::canOpen(auth()->user(), 'reimbursement')))
                    @include('filament.pages.scm.partials.apca-finance-documents')
                @endif
                @if($record->status === 'submitted')<p role="status">{{ __('Sudah dikirim pada :date. Menunggu penerimaan :team.', ['date' => $record->submitted_at?->format('d/m/Y H:i'), 'team' => __($processorLabel)]) }}</p>@endif
                @if($record->sourceAtkRequest)
                    <p class="scm-help">{{ __('Sumber permintaan ATK: :number. Jumlah awal PR berasal dari kekurangan stok saat draft dibuat; periksa kembali sebelum mengajukan persetujuan.', ['number' => $record->sourceAtkRequest->request_number]) }}</p>
                @endif
                @if($record->numberReservation && (int) $record->numberReservation->requester_id !== (int) $record->requester_id)
                    <p class="scm-help">{{ __('Permintaan dibuat oleh :author untuk pemohon :requester.', ['author' => $record->numberReservation->requester->name, 'requester' => $record->requester->name]) }}</p>
                @endif
                @if($canEditDraft)
                    <section class="scm-panel" aria-label="{{ __('Status pengajuan') }}">
                        <h3>{{ __('Belum diajukan') }}</h3>
                        @if($submissionIssue)
                            <p role="alert">{{ __($submissionIssue) }} {{ __('Pengajuan belum diteruskan kepada atasan.') }}</p>
                        @elseif($submissionPlan)
                            @if($submissionPlan['is_custom'])
                                @if($submissionPlan['supervisor'])<p>{{ __('Persetujuan SPV') }}: {{ $submissionPlan['supervisor']->name }}.</p>@endif
                                @if($submissionPlan['acknowledger'] && !$submissionPlan['manager_request'])<p>{{ __('Setelah diajukan, Acknowledged by ditugaskan kepada :name.', ['name' => $submissionPlan['acknowledger']->name]) }}</p>@endif
                                @if($submissionPlan['crosschecker'])<p>Crosschecked by: {{ $submissionPlan['crosschecker']->name }}.</p>@endif
                                <p>Approved by: {{ $submissionPlan['approver']->name }}.</p>
                            @elseif($submissionPlan['manager_request'])
                                <p>{{ __('Pengajuan atasan akan diteruskan ke CBO :name', ['name' => $submissionPlan['cbo']->name]) }}{{ $submissionPlan['coo'] ? __(', kemudian COO :name', ['name' => $submissionPlan['coo']->name]) : '' }}.</p>
                            @else
                                @if($submissionPlan['supervisor'])<p>{{ __('Persetujuan pertama ditugaskan kepada SPV :name.', ['name' => $submissionPlan['supervisor']->name]) }}</p>@endif
                                <p>{{ __('Setelah diajukan, Acknowledged by ditugaskan kepada :name, lalu dilanjutkan ke CBO :cbo', ['name' => $submissionPlan['acknowledger']->name, 'cbo' => $submissionPlan['cbo']->name]) }}{{ $submissionPlan['coo'] ? __(' dan COO :name', ['name' => $submissionPlan['coo']->name]) : '' }}.</p>
                            @endif
                            @if($canSubmitRequest)
                                <p>{{ __($record->hasPreparedSignature()
                                    ? 'Tanda tangan pembuat sudah tersimpan. Klik Ajukan persetujuan :type untuk mengirim pengajuan.'
                                    : 'Tanda tangani Requested by, lalu klik Ajukan persetujuan :type.', ['type' => $record->need_type === 'PROJECT' ? 'Project' : 'HO']) }}</p>
                            @endif
                        @endif
                    </section>
                @endif
                @include('filament.pages.scm.partials.request-routing', ['routingEditing' => false])
                @include('filament.pages.scm.partials.request-sheet', ['sheetEditing' => false])
                @include('filament.pages.scm.partials.approval-progress')
                <div class="scm-actions"><a href="{{ route('scm.request-print', $record) }}" target="_blank" rel="noopener">{{ __('Cetak / PDF') }}</a>@if($canEditDraft)<button type="button" wire:click="editDraft">{{ __('Edit draft') }}</button>@endif
                @if($canSubmitRequest)<x-filament::button wire:click="submitRequest" wire:loading.attr="disabled" :disabled="filled($submissionIssue)">{{ __('Ajukan persetujuan :type', ['type' => $record->need_type === 'PROJECT' ? 'Project' : 'HO']) }}</x-filament::button>@endif
                </div>
                @if($record->status === 'draft' && $submissionIssue)<p class="scm-help">{{ __('Pengajuan belum dapat dikirim. Minta administrator melengkapi pemetaan atasan dan penandatangan yang ditampilkan di atas.') }}</p>@endif
                @if($canManage && $record->status === 'submitted')
                <form wire:submit="receiveRequest" class="scm-item"><h3>Penerimaan {{ $processorLabel }}</h3><x-filament::button type="submit" wire:loading.attr="disabled">Terima oleh {{ $processorLabel }}</x-filament::button></form>
                @endif
                <section class="scm-doc-card" aria-label="{{ __('Lampiran permintaan') }}">
                    <h3>{{ __('Lampiran permintaan') }}</h3>
                    @if($record->attachments->isNotEmpty())
                        <div class="scm-doc-links">
                            @foreach($record->attachments as $file)<a href="{{ route('scm.download', $file) }}">{{ __('Unduh :file', ['file' => $file->original_name]) }}</a>@endforeach
                        </div>
                    @else
                        <p class="scm-help">{{ __('Belum ada lampiran permintaan.') }}</p>
                    @endif
                </section>
                @include('filament.pages.scm.partials.procurement-result')
                @if ($record->kind === 'SR' && $record->purchaseOrder)
                    <livewire:scm-service-receipts :order-id="$record->purchaseOrder->id" :key="'sr-receiving-'.$record->id" />
                @elseif ($record->kind === 'SR' && $record->status === 'completed')
                    <p class="scm-help">{{ __('Penerimaan jasa tersedia setelah PO jasa disimpan.') }}</p>
                @endif
                @if($canManage && $record->kind === 'PR' && $record->purchaseOrder)
                    <div class="scm-actions"><a href="{{ \App\Filament\Pages\Inventory::getUrl(['data'=>'requests','cari'=>$record->number]) }}">Lihat penerimaan barang di Inventori</a></div>
                @endif
            @elseif($tab === 'quotes' && $canManage)
                <h3>Kandidat vendor</h3><p>Bandingkan penawaran dari minimal tiga vendor. Kandidat tercatat: <strong>{{ $record->candidates->count() }}</strong>.</p>
                @forelse($record->candidates as $c)<section class="scm-item" wire:key="candidate-{{ $c->id }}"><h4>{{ $c->vendor->name }}</h4><p>Tindak lanjut: {{ str_replace('_', ' ', $c->followup_status) }}. @if($c->requested_at)Diminta: {{ $c->requested_at }}.@endif</p>
                    @if(in_array($record->status, ['sourcing', 'quotations', 'evaluation']))<button type="button" wire:click="prepareQuotation({{ $c->id }})">{{ $c->quotations->isEmpty() ? 'Masukkan penawaran' : 'Buat revisi penawaran' }}</button>@endif
                    @forelse($c->quotations as $q)<p>Versi {{ $q->version }} · {{ $q->number }} · {{ \App\Services\Scm\Decimal::money($q->total_minor, $q->currency) }}</p>@foreach($q->attachments as $file)<p><a href="{{ route('scm.download', $file) }}">Dokumen penawaran: {{ $file->original_name }}</a></p>@endforeach @empty<p>Penawaran belum dicatat.</p>@endforelse
                </section>@empty<p>Belum ada kandidat vendor. @if($record->status === 'submitted')Terima permintaan oleh {{ $processorLabel }} terlebih dahulu melalui tab Permintaan.@endif</p>@endforelse
                @if(in_array($record->status, ['sourcing', 'quotations', 'evaluation']))
                    @if($candidateVendors->isNotEmpty())
                        <form wire:submit="addCandidate" class="scm-item">
                            <div class="scm-grid">
                                <x-scm.select model="candidate.vendor_id" label="Vendor kandidat" :options="$candidateVendors->pluck('name', 'id')" help="Setiap perusahaan hanya bisa ditambahkan sekali, meskipun kode vendornya berbeda." required />
                                <x-scm.field model="candidate.requested_at" label="Tanggal diminta penawaran" type="date" />
                                <x-scm.select model="candidate.followup_status" label="Tindak lanjut" :options="['belum_diminta'=>'Belum diminta','diminta'=>'Diminta','diterima'=>'Diterima','ditindaklanjuti'=>'Ditindaklanjuti']" required />
                            </div>
                            <x-filament::button type="submit">Tambah kandidat</x-filament::button>
                        </form>
                    @else
                        <p class="scm-help" role="status">Tidak ada vendor lain yang bisa ditambahkan. Periksa vendor aktif dengan jenis penyedia {{ $record->kind === 'SR' ? 'Jasa' : 'Barang' }} atau Barang dan jasa di Master Vendor.</p>
                    @endif
                @endif
                @if($quotationCandidateId && in_array($record->status, ['sourcing', 'quotations', 'evaluation']))
                <form wire:submit="saveQuotation" class="scm-item" wire:key="quotation-editor-{{ $quotationCandidateId }}"><h3>Penawaran: {{ $record->candidates->firstWhere('id', $quotationCandidateId)?->vendor->name }}</h3><p>Nilai uang tanpa pemisah ribuan; gunakan koma untuk desimal. Pajak dan diskon diisi nominal, bukan persentase. Catat pajak sesuai quotation asli. Pada CBE, pajak dihitung ulang menggunakan PPN 11% atau Non PKP; pajak quotation tidak ditambahkan dua kali.</p><div class="scm-grid">
                    <x-scm.field model="quotation.number" label="Nomor quotation" required /><x-scm.field model="quotation.date" label="Tanggal quotation" type="date" required /><x-scm.field model="quotation.valid_until" label="Berlaku sampai" type="date" />
                    <x-scm.select model="quotation.currency" label="Mata uang" :options="array_combine(config('scm.currencies'), config('scm.currencies'))" required /><x-scm.field model="quotation.lead_time" label="Waktu penyediaan" required /><x-scm.field model="quotation.payment_terms" label="Syarat pembayaran" multiline required /><x-scm.field model="quotation.extra" label="Biaya tambahan header" inputmode="decimal" required /><x-scm.field model="quotation.notes" label="Catatan / hasil negosiasi" multiline />
                </div>
                @foreach($quotation['lines'] as $i => $line)<fieldset class="scm-item"><legend>Item {{ $i+1 }} · {{ $record->items->firstWhere('id', $line['request_item_id'])?->name }}</legend><div class="scm-grid">
                    <x-scm.field model="quotation.lines.{{ $i }}.description" label="Spesifikasi ditawarkan" multiline required /><x-scm.field model="quotation.lines.{{ $i }}.quantity" label="Jumlah ditawarkan" inputmode="decimal" required /><x-scm.field model="quotation.lines.{{ $i }}.unit" label="Satuan ditawarkan" required /><x-scm.field model="quotation.lines.{{ $i }}.price" label="Harga satuan" inputmode="decimal" required /><x-scm.field model="quotation.lines.{{ $i }}.discount" label="Diskon nominal baris" inputmode="decimal" required /><x-scm.field model="quotation.lines.{{ $i }}.tax" label="Pajak nominal atas neto baris" inputmode="decimal" required />
                </div></fieldset>@endforeach
                <x-scm.field model="quotationFiles.{{ $quotationCandidateId }}" label="Dokumen penawaran vendor" type="file" accept=".pdf,.jpg,.jpeg,.png" help="PDF, JPG, atau PNG. Dokumen disimpan bersama versi penawaran ini." />
                @if(($quotationFiles[$quotationCandidateId] ?? null) instanceof \Illuminate\Http\UploadedFile)
                    <p class="scm-help">File dipilih: {{ $quotationFiles[$quotationCandidateId]->getClientOriginalName() }}</p>
                @endif
                <p class="scm-help" role="status" wire:loading wire:target="quotationFiles.{{ $quotationCandidateId }}">Mengunggah dokumen penawaran...</p>
                <div class="scm-actions">
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="quotationFiles.{{ $quotationCandidateId }},saveQuotation">Simpan versi penawaran</x-filament::button>
                    <button type="button" wire:click="cancelQuotation" wire:loading.attr="disabled" wire:target="quotationFiles.{{ $quotationCandidateId }},saveQuotation">Batal mengisi penawaran</button>
                </div><p class="scm-help">Server menghitung jumlah × harga satuan, dikurangi diskon, ditambah pajak dan biaya tambahan header satu kali.</p></form>
                @endif
            @elseif($tab === 'cbe' && $canManage)
                @if($record->status === 'submitted')
                    <p>Terima permintaan oleh {{ $processorLabel }} terlebih dahulu melalui tab Permintaan. Setelah penawaran vendor dicatat, CBE dapat disusun di sini.</p>
                @else
                    @include('filament.pages.scm.partials.cbe-panel')
                @endif
            @elseif($tab === 'po' && $canManage)
                @include('filament.pages.scm.partials.purchase-order')
            @elseif($tab === 'legal' && $canManage)
                <h3>Kelengkapan administratif vendor terpilih</h3><p>Checklist menggunakan persyaratan saat pengumpulan dimulai. Kelengkapan ini tidak memverifikasi keaslian dokumen ke instansi penerbit.</p><p class="scm-help">Dokumen Form 005 yang diterima {{ $processorLabel }} tersedia sebagai versi dokumen vendor. Pilih versinya dan simpan status Diterima pada setiap checklist yang sesuai. Penerimaan Form 005 tidak otomatis menyelesaikan checklist pengadaan.</p>
                @if(!$record->legalCase)<p>Finalkan CBE lalu mulai pengumpulan legalitas dari tab CBE.</p>@else
                @if(($record->legalCase->document_basis_snapshot['source'] ?? null) === 'form005')<p class="scm-help" role="status">Checklist mengikuti Form 005 yang sudah diterima {{ $processorLabel }} untuk {{ $record->legalCase->document_basis === 'foreign_company' ? 'perusahaan luar Indonesia' : 'vendor Indonesia' }}. Dokumen tetap diperiksa dan diterima satu per satu pada pengadaan ini.</p>@endif
                    @if(($record->legalCase->document_basis_snapshot['source'] ?? null) === \App\Services\Scm\ApcaVendorChecklist::PROFILE)<p class="scm-help" role="status">Checklist mengikuti Registrasi Vendor APCA yang diterima SCM. Periksa dokumen untuk pengadaan ini.</p>@endif
                @if($record->legalCase->document_basis === 'npwp_ktp')
                    <p class="scm-help" role="status">{{ ($record->legalCase->document_basis_snapshot['source'] ?? null) === 'form005' ? 'Vendor Indonesia tanpa dokumen perusahaan: NPWP dan KTP wajib diterima beserta file.' : 'Pengganti SBU/NIB: NPWP dan KTP wajib diterima beserta file. SBU/NIB menjadi opsional; persyaratan lain pada checklist tetap berlaku.' }}</p>
                @elseif($record->status === 'legal' && $record->legalCase->document_basis !== 'foreign_company')
                    <form wire:submit="useAlternativeDocuments" class="scm-item">
                        <h4>Vendor tidak memiliki SBU/NIB</h4>
                        <p>Gunakan NPWP dan KTP sebagai pengganti. Kedua dokumen wajib diterima beserta file sebelum pengadaan diselesaikan.</p>
                        <x-scm.field model="alternativeDocumentReason" label="Alasan penggunaan dokumen pengganti" required />
                        <button type="submit" wire:loading.attr="disabled" wire:target="useAlternativeDocuments">Gunakan NPWP dan KTP</button>
                    </form>
                @endif
                @forelse($record->legalCase->items->sortByDesc('is_required') as $item)<form wire:key="legal-item-{{ $item->id }}" wire:submit="updateLegal({{ $item->id }})" class="scm-item"><h4>{{ $item->document_name }} · {{ $item->is_required ? 'Wajib' : 'Opsional' }}</h4>
                    @if($record->status === 'completed')<p>{{ str_replace('_', ' ', $item->status) }} · Versi dokumen {{ $item->document?->version ?? '-' }}</p>
                    @else<div class="scm-grid"><x-scm.select model="legal.{{ $item->id }}.status" label="Status dokumen" :options="['belum_diminta'=>'Belum diminta','diminta'=>'Diminta','diterima'=>'Diterima','perlu_perbaikan'=>'Perlu perbaikan']" required /><x-scm.select model="legal.{{ $item->id }}.vendor_document_id" label="Versi dokumen vendor" :options="$documents->where('document_type_id',$item->document_type_id)->mapWithKeys(fn($d)=>[$d->id => $d->title.' · versi '.$d->version.' · '.$d->number.($d->expires_at ? ' · berlaku '.$d->expires_at->format('d/m/Y') : '')])" /><x-scm.field model="legal.{{ $item->id }}.correction_notes" label="Catatan / alasan perbaikan" multiline /></div><button type="submit" wire:loading.attr="disabled">Simpan checklist {{ $item->document_name }}</button>@endif
                    @foreach($item->document?->attachments ?? [] as $file)<p><a href="{{ route('scm.download',$file) }}">Unduh {{ $file->original_name }}</a></p>@endforeach
                </form>@empty<p>Belum ada persyaratan pada pengadaan ini. {{ $processorLabel }} dapat menambahkan persyaratan dengan alasan sebelum penyelesaian.</p>@endforelse
                @if($record->status === 'legal')<form wire:submit="changeRequirement" class="scm-item"><h4>Ubah persyaratan proses ini</h4><div class="scm-grid"><x-scm.select model="requirementChange.document_type_id" label="Jenis dokumen" :options="$types->where('is_active',true)->pluck('name','id')" required /><x-scm.check model="requirementChange.is_required" label="Wajib untuk pengadaan ini" /><x-scm.field model="requirementChange.reason" label="Alasan perubahan persyaratan" required /></div><button type="submit">Simpan perubahan persyaratan</button></form><x-filament::button wire:click="completeRequest" wire:confirm="Selesaikan pengadaan dalam cakupan PR/SR, CBE, dan legalitas?" wire:loading.attr="disabled">Selesaikan pengadaan</x-filament::button>@endif
                @endif
            @elseif($tab === 'history' && $canManage)
                <h3>Riwayat tindakan</h3>@forelse($record->audits as $audit)<article class="scm-item"><h4>{{ str_replace('_',' ',$audit->action) }}</h4><p>{{ $audit->actor->name }} · {{ $audit->created_at->format('d/m/Y H:i:s') }}</p>@if($audit->reason)<p>Alasan: {{ $audit->reason }}</p>@endif<details><summary>Rincian perubahan</summary><pre>{{ json_encode($audit->changes, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details></article>@empty<p>Belum ada tindakan.</p>@endforelse
            @endif
            @if(($tab === 'request' && $canEditDraft) || ($tab === 'cbe' && $canManage && $record->cbe && in_array($record->status, ['sourcing', 'quotations', 'evaluation'])))
            <form wire:submit="uploadAttachment" class="scm-item"><h3>{{ __($tab === 'cbe' ? 'Tambahkan lampiran CBE' : 'Tambahkan lampiran permintaan') }}</h3><div class="scm-grid">
                @if($tab === 'cbe')
                <x-scm.select model="attachmentTargetId" label="Target lampiran" :options="[$record->cbe->id => $record->cbe->number]" required />@endif
                <x-scm.field model="attachmentFile" :label="__('File lampiran PDF/JPG/PNG')" type="file" accept=".pdf,.jpg,.jpeg,.png" required :help="__('Maksimal sesuai batas unggahan SCM; file tersimpan privat.')" />
            </div><button type="submit" wire:loading.attr="disabled">{{ __('Unggah lampiran') }}</button></form>@endif
        </section>
        @endif
    @elseif($section === 'vendors' && $isScm)
        @include('filament.pages.scm-vendors')
    @elseif($section === 'settings')
        @if($configure)
            @include('filament.pages.scm-settings')
        @else
            @include('filament.pages.scm.partials.approval-settings')
        @endif
    @endif
</div>
</x-filament-panels::page>
