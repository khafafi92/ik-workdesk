<x-filament-panels::page>
<div class="scm-workspace" x-on:scm-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus())"
    @if($requestKind && $section === 'mine' && !$editing && !$choosingCompany && (!$record || !in_array($record->status, ['draft', 'completed'], true))) wire:poll.10s.visible="refreshProgress" @endif>
    @if($isSuperuser)<p class="scm-help">{{ __('Akses superuser: seluruh pengguna dan departemen. Tanda tangan dan riwayat tindakan memakai identitas :name.', ['name' => auth()->user()->name]) }}</p>@endif
    @if($isScm || $configure)<nav class="scm-actions ik-list-tabs" aria-label="{{ __('Bagian pengadaan') }}">
        @foreach([($requestKind ? 'mine' : 'queue') => ($requestKind ?? 'Permintaan'), 'vendors' => 'Master Vendor', 'settings' => 'Pengaturan'] as $key => $label)
            @if((in_array($key, ['mine', 'queue', 'vendors']) && $isScm) || ($key === 'settings' && $configure))
            <button type="button" wire:click="switchSection('{{ $key }}')" @if($section === $key) aria-current="page" @endif>{{ __($label) }}</button>
            @endif
        @endforeach
    </nav>@endif
    <p role="status" wire:loading.delay wire:target.except="refreshProgress, quotation, cbeForm">{{ __('Memuat atau menyimpan data pengadaan. Mohon tunggu...') }}</p>
    @if($errors->any())<div class="scm-error" role="alert"><h2>{{ __('Periksa data berikut') }}</h2><ul>@foreach($errors->all() as $error)<li>{{ __($error) }}</li>@endforeach</ul></div>@endif

    @if(in_array($section, ['mine', 'queue']))
        @if(!$editing && !$choosingCompany && !$record)
        <section class="scm-panel" aria-label="{{ __('Ringkasan pengadaan sesuai akses') }}">
            <h2>{{ __('Progres pengadaan') }}</h2>
            <dl class="scm-summary">@foreach($statusOptions as $key => $label)<div><dt>{{ $label }}</dt><dd>{{ $summary[$key] ?? 0 }}</dd></div>@endforeach</dl>
            @if($isScm)<p>{{ __('Dokumen wajib yang belum lengkap pada pengadaan aktif sesuai akses:') }} <strong>{{ $missingDocuments }}</strong>.</p>@endif
        </section>
        @endif
        @if(!$selected && !$editing && !$choosingCompany)
        <section class="scm-panel ik-list-section">
            <header class="scm-heading"><h2>{{ $requestKind ?? __('Daftar permintaan') }}</h2>@if($canRequest)<x-filament::button wire:click="chooseCompany">{{ __('Buat :kind', ['kind' => $requestKind]) }}</x-filament::button>@endif</header>
            @if($requestKind)<p class="scm-help">{{ __('Ajukan PR/SR dari menu Permintaan. Setelah disetujui, HO diproses Purchasing Officer dan Project diproses SCM sesuai entitas.') }}</p>
            @else
                <p class="scm-help">{{ __($processorLabel === 'SCM' ? 'Antrean Project mengikuti perusahaan dan penugasan penerima pengadaan.' : 'Antrean HO untuk KPMOG dan APCA mengikuti penugasan penerima pengadaan.') }} {{ __('Buat PR atau SR melalui menu Permintaan.') }}</p>
            @endif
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
                                $route = $receiptRoutes->get($r->company.'-'.$r->need_type);
                            @endphp
                            <tr wire:key="procurement-list-{{ $r->id }}">
                                <td><span class="ik-board-task-no">{{ $r->number }}</span> {{ $r->title }}</td>
                                <td>{{ $r->company }} / {{ $r->need_type === 'HO' ? 'HO' : 'Project' }}<br>{{ __('Penangan: :team', ['team' => $processor]) }}</td>
                                <td>{{ $r->department->name }}</td>
                                <td>{{ $r->date->format('d/m/Y') }}</td>
                                <x-scm.request-status-cell :status="$r->displayStatus()">
                                    {{ match ($r->status) {
                                        'submitted' => $route && ! $route->is_active ? __('Penerima belum aktif') : __('Menunggu penerimaan :team', ['team' => $route ? $route->receiver->name.' ('.$processor.')' : $processor]),
                                        'sourcing' => __('Diterima :team', ['team' => $processor]),
                                        default => $statuses[$r->displayStatus()],
                                    } }}
                                </x-scm.request-status-cell>
                                <td><button type="button" wire:click="open({{ $r->id }})">{{ __('Buka permintaan') }}</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if($records->isEmpty())
                    <p class="ik-list-empty">{{ __('Belum ada permintaan sesuai filter.') }} @if($canRequest){{ __('Gunakan Buat :kind untuk mengajukan permintaan.', ['kind' => $requestKind]) }}@else{{ __('Permintaan yang sesuai dengan penugasan Anda akan tampil di sini.') }}@endif</p>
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
            @if($requestKind === 'PR')
                <p class="scm-help">{{ __('Di kolom Material, cari barang berdasarkan kode, nama, merek, atau model. Untuk barang baru, isi nama material secara manual.') }}</p>
            @endif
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
            @if($canManage && ($record->status !== 'submitted' || $canReceive))
                @include('filament.pages.scm.partials.next-action')
            @endif
            @if($tab === 'request')
                @if($canEditDraft && $record->approval_outcome)
                    @php($decision = $record->approvals->where('round', $record->approval_round)->firstWhere('status', $record->approval_outcome))
                    <strong>{{ __('Alasan keputusan') }}</strong>
                    <p class="break-words">{{ $decision?->notes }}</p>
                    <p class="scm-help">{{ __('Periksa alasan di atas, perbaiki draft, lalu tanda tangani dan ajukan ulang dengan nomor yang sama.') }}</p>
                @endif
                @if($record->kind === 'PR' && $record->company === 'APCA'
                    && \App\Services\Scm\Access::authors(auth()->user(), $record)
                    && \Illuminate\Support\Facades\Schema::hasColumn('finance_requests', 'procurement_id')
                    && (\App\Services\Finance\Requests::canOpen(auth()->user(), 'payment', 'APCA')
                        || \App\Services\Finance\Requests::canOpen(auth()->user(), 'reimbursement')))
                    @include('filament.pages.scm.partials.apca-finance-documents')
                @endif
                @if($record->status === 'submitted')
                    @if($receiptRoute && ! $receiptRoute->is_active)
                        <p role="status">{{ __('Penerima belum aktif. Hubungi pengelola Master Penerima Pengadaan.') }}</p>
                    @else
                        <p role="status">{{ __('Sudah dikirim pada :date. Menunggu penerimaan :team.', ['date' => $record->submitted_at?->format('d/m/Y H:i'), 'team' => $receiptRoute ? $receiptRoute->receiver->name.' ('.__($processorLabel).')' : __($processorLabel)]) }}</p>
                    @endif
                @endif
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
                @if($canEditDraft && $submissionIssue)
                    <p class="scm-help" id="scm-submission-issue">
                        <strong>{{ __('Pengajuan :type belum bisa dikirim.', ['type' => $record->need_type === 'PROJECT' ? 'Project' : 'HO']) }}</strong>
                        {{ __($submissionIssue) }}
                        {{ __('Minta admin memeriksa Master Approval untuk :kind, :company, departemen :department.', ['kind' => $record->kind, 'company' => $record->company, 'department' => $record->department->name]) }}
                    </p>
                @endif
                <div class="scm-actions"><a href="{{ route('scm.request-print', $record) }}" target="_blank" rel="noopener">{{ __('Cetak / PDF') }}</a>@if($canEditDraft)<button type="button" wire:click="editDraft">{{ __('Edit draft') }}</button>@endif
                @if($canSubmitRequest)<x-filament::button wire:click="submitRequest" wire:loading.attr="disabled" :disabled="filled($submissionIssue)" :aria-describedby="$submissionIssue ? 'scm-submission-issue' : null">{{ __('Ajukan persetujuan :type', ['type' => $record->need_type === 'PROJECT' ? 'Project' : 'HO']) }}</x-filament::button>@endif
                </div>
                @if($canReceive)
                <form wire:submit="receiveRequest" class="scm-item"><h3>{{ __('Penerimaan oleh :team', ['team' => __($processorLabel)]) }}</h3><x-filament::button type="submit" wire:loading.attr="disabled">{{ __('Terima permintaan') }}</x-filament::button></form>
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
                    <div class="scm-actions"><a href="{{ \App\Filament\Pages\Inventory::getUrl(['data'=>'requests','cari'=>$record->number]) }}">{{ __('Lihat penerimaan barang di Inventori') }}</a></div>
                @endif
            @elseif($tab === 'quotes' && $canManage)
                @php($canSource = in_array($record->status, ['sourcing', 'quotations', 'evaluation'], true) && $record->cbe?->status !== 'final')
                <h3>{{ __('Kandidat vendor') }}</h3>
                <p role="status">{{ __('Kandidat: :total. Vendor yang sudah memberikan penawaran: :received.', ['total' => $record->candidates->count(), 'received' => $quotedVendorCount]) }}</p>
                @if($canSource && $record->candidates->contains(fn ($candidate) => $candidate->quotations->isEmpty()))
                    <p class="scm-help">{{ __('Catat permintaan atau tindak lanjut setelah menghubungi vendor. WorkDesk tidak mengirim pesan. Jika penawaran sudah ada, langsung masukkan penawaran.') }}</p>
                @endif
                @forelse($record->candidates as $c)
                <section class="scm-item" wire:key="candidate-{{ $c->id }}" aria-labelledby="candidate-name-{{ $c->id }}">
                    <h4 id="candidate-name-{{ $c->id }}">{{ $c->vendor->name }}</h4>
                    @php($followUps = $vendorFollowUps->get($c->id))
                    @php($quotationStatus = $c->quotations->isNotEmpty() ? 'diterima' : $c->followup_status)
                    <p role="status">
                        {{ __('Status penawaran') }}: <strong>{{ __(ucfirst(str_replace('_', ' ', $quotationStatus))) }}</strong>
                        @if($c->requested_at)
                            · {{ __('Diminta pada :date', ['date' => \Illuminate\Support\Carbon::parse($c->requested_at)->format('d/m/Y')]) }}
                        @endif
                        @if($followUps)
                            · {{ __('Tindak lanjut: :count. Terakhir pada :date oleh :name.', ['count' => $followUps->count(), 'date' => $followUps->first()->created_at->format('d/m/Y H:i'), 'name' => $followUps->first()->actor->name]) }}
                        @endif
                    </p>
                    @if($canSource && ! $quotationCandidateId)
                        <div class="scm-actions">
                            @if($quotationStatus !== 'diterima' && $c->vendor->is_active)
                                @if($quotationStatus === 'belum_diminta')
                                    <button type="button" wire:click="requestQuotation({{ $c->id }})" wire:loading.attr="disabled"
                                        wire:confirm="{{ __('Catat bahwa Anda sudah meminta penawaran kepada :vendor hari ini?', ['vendor' => $c->vendor->name]) }}">{{ __('Tandai sudah diminta') }}</button>
                                @endif
                                <button type="button" wire:click="followUpQuotation({{ $c->id }})" wire:loading.attr="disabled"
                                    wire:confirm="{{ __('Catat bahwa Anda sudah menghubungi kembali :vendor hari ini?', ['vendor' => $c->vendor->name]) }}">{{ __('Tindak lanjuti') }}</button>
                            @endif
                            <button type="button" wire:click="prepareQuotation({{ $c->id }})" wire:loading.attr="disabled">{{ __($c->quotations->isEmpty() ? 'Masukkan penawaran' : 'Buat revisi penawaran') }}</button>
                        </div>
                    @endif
                    @forelse($c->quotations as $q)<p>{{ __('Versi') }} {{ $q->version }} · {{ $q->number }} · {{ \App\Services\Scm\Decimal::money($q->total_minor, $q->currency) }}</p>@foreach($q->attachments as $file)<p><a href="{{ route('scm.download', $file) }}">{{ __('Dokumen penawaran:') }} {{ $file->original_name }}</a></p>@endforeach @empty<p>{{ __('Penawaran belum dicatat.') }}</p>@endforelse
                </section>@empty<p>{{ __('Belum ada kandidat vendor.') }} @if($record->status === 'submitted'){{ __('Terima permintaan di tab Permintaan terlebih dahulu.') }}@endif</p>@endforelse
                @if($canSource)
                    @if($candidateVendors->isNotEmpty())
                        <form wire:submit="addCandidate" class="scm-item" wire:key="add-candidate-{{ $record->id }}">
                            <x-scm.select model="candidate.vendor_id" :label="__('Vendor kandidat')" :options="$candidateVendors->pluck('name', 'id')" :help="__('Setiap perusahaan hanya bisa ditambahkan sekali, meskipun kode vendornya berbeda.')" required />
                            <div class="scm-actions">
                                <x-filament::button type="submit" wire:loading.attr="disabled">{{ __('Tambah kandidat') }}</x-filament::button>
                            </div>
                        </form>
                    @elseif($record->candidates->count() < \App\Services\Scm\Workflow::MIN_QUOTED_VENDORS)
                        <p class="scm-help" role="status">{{ __('Tidak ada vendor lain yang bisa ditambahkan. Periksa vendor aktif untuk :type atau Barang dan jasa di Master Vendor.', ['type' => __($record->kind === 'SR' ? 'Jasa' : 'Barang')]) }}</p>
                    @endif
                @endif
                @if($quotationCandidateId && $canSource)
                @include('filament.pages.scm.partials.quotation-editor')
                @endif
            @elseif($tab === 'cbe' && $canManage)
                @if($record->status === 'submitted')
                    <p>{{ __('Terima permintaan di tab Permintaan terlebih dahulu.') }} {{ __('Setelah penawaran vendor dicatat, CBE dapat disusun di sini.') }}</p>
                @else
                    @include('filament.pages.scm.partials.cbe-panel')
                @endif
            @elseif($tab === 'po' && $canManage)
                @include('filament.pages.scm.partials.purchase-order')
            @elseif($tab === 'legal' && $canManage)
                <h3>{{ __('Kelengkapan administratif vendor terpilih') }}</h3><p>{{ __('Checklist menggunakan persyaratan saat pengumpulan dimulai. Kelengkapan ini tidak memverifikasi keaslian dokumen ke instansi penerbit.') }}</p><p class="scm-help">{{ __('Pilih versi dokumen Form 005 yang diterima :team dan simpan status Diterima untuk setiap persyaratan. Penerimaan Form 005 tidak otomatis menyelesaikan daftar periksa.', ['team' => __($processorLabel)]) }}</p>
                @if(!$record->legalCase)<p>{{ __('Finalkan CBE lalu mulai pengumpulan legalitas dari tab CBE.') }}</p>@else
                @if(($record->legalCase->document_basis_snapshot['source'] ?? null) === 'form005')<p class="scm-help" role="status">{{ __('Daftar periksa mengikuti Form 005 yang diterima :team untuk :type. Periksa dan terima setiap dokumen secara terpisah.', ['team' => __($processorLabel), 'type' => __($record->legalCase->document_basis === 'foreign_company' ? 'perusahaan luar Indonesia' : 'vendor Indonesia')]) }}</p>@endif
                    @if(($record->legalCase->document_basis_snapshot['source'] ?? null) === \App\Services\Scm\ApcaVendorChecklist::PROFILE)<p class="scm-help" role="status">{{ __('Checklist mengikuti Registrasi Vendor APCA yang diterima SCM. Periksa dokumen untuk pengadaan ini.') }}</p>@endif
                @if($record->legalCase->document_basis === 'npwp_ktp')
                    <p class="scm-help" role="status">{{ __(($record->legalCase->document_basis_snapshot['source'] ?? null) === 'form005' ? 'Vendor Indonesia tanpa dokumen perusahaan: NPWP dan KTP wajib diterima beserta file.' : 'Pengganti SBU/NIB: NPWP dan KTP wajib diterima beserta file. SBU/NIB menjadi opsional; persyaratan lain pada checklist tetap berlaku.') }}</p>
                @elseif($record->status === 'legal' && $record->legalCase->document_basis !== 'foreign_company')
                    <form wire:submit="useAlternativeDocuments" class="scm-item">
                        <h4>{{ __('Vendor tidak memiliki SBU/NIB') }}</h4>
                        <p>{{ __('Gunakan NPWP dan KTP sebagai pengganti. Kedua dokumen wajib diterima beserta file sebelum pengadaan diselesaikan.') }}</p>
                        <x-scm.field model="alternativeDocumentReason" :label="__('Alasan penggunaan dokumen pengganti')" required />
                        <button type="submit" wire:loading.attr="disabled" wire:target="useAlternativeDocuments">{{ __('Gunakan NPWP dan KTP') }}</button>
                    </form>
                @endif
                @forelse($record->legalCase->items->sortByDesc('is_required') as $item)<form wire:key="legal-item-{{ $item->id }}" wire:submit="updateLegal({{ $item->id }})" class="scm-item"><h4>{{ $item->document_name }} · {{ __($item->is_required ? 'Wajib' : 'Opsional') }}</h4>
                    @if($record->status === 'completed')<p>{{ __(ucfirst(str_replace('_', ' ', $item->status))) }} · {{ __('Versi dokumen') }} {{ $item->document?->version ?? '-' }}</p>
                    @else<div class="scm-grid"><x-scm.select model="legal.{{ $item->id }}.status" :label="__('Status dokumen')" :options="array_map('__', ['belum_diminta'=>'Belum diminta','diminta'=>'Diminta','diterima'=>'Diterima','perlu_perbaikan'=>'Perlu perbaikan'])" required /><x-scm.select model="legal.{{ $item->id }}.vendor_document_id" :label="__('Versi dokumen vendor')" :options="$documents->where('document_type_id',$item->document_type_id)->mapWithKeys(fn($d)=>[$d->id => $d->title.' · '.__('versi').' '.$d->version.' · '.$d->number.($d->expires_at ? ' · '.__('berlaku sampai').' '.$d->expires_at->format('d/m/Y') : '')])" /><x-scm.field model="legal.{{ $item->id }}.correction_notes" :label="__('Catatan / alasan perbaikan')" multiline /></div><button type="submit" wire:loading.attr="disabled">{{ __('Simpan checklist') }} {{ $item->document_name }}</button>@endif
                    @foreach($item->document?->attachments ?? [] as $file)<p><a href="{{ route('scm.download',$file) }}">{{ __('Unduh') }} {{ $file->original_name }}</a></p>@endforeach
                </form>@empty<p>{{ __('Belum ada persyaratan pada pengadaan ini. :team dapat menambahkan persyaratan beserta alasan sebelum pengadaan selesai.', ['team' => __($processorLabel)]) }}</p>@endforelse
                @if($record->status === 'legal')<form wire:submit="changeRequirement" class="scm-item"><h4>{{ __('Ubah persyaratan proses ini') }}</h4><div class="scm-grid"><x-scm.select model="requirementChange.document_type_id" :label="__('Jenis dokumen')" :options="$types->where('is_active',true)->pluck('name','id')" required /><x-scm.check model="requirementChange.is_required" :label="__('Wajib untuk pengadaan ini')" /><x-scm.field model="requirementChange.reason" :label="__('Alasan perubahan persyaratan')" required /></div><button type="submit">{{ __('Simpan perubahan persyaratan') }}</button></form><x-filament::button wire:click="completeRequest" wire:confirm="{{ __('Selesaikan pengadaan dalam cakupan PR/SR, CBE, dan legalitas?') }}" wire:loading.attr="disabled">{{ __('Selesaikan pengadaan') }}</x-filament::button>@endif
                @endif
            @elseif($tab === 'history' && $canManage)
                <h3>{{ __('Riwayat tindakan') }}</h3>@forelse($record->audits as $audit)<article class="scm-item"><h4>{{ __(str_replace('_', ' ', $audit->action)) }}</h4><p>{{ $audit->actor->name }} · {{ $audit->created_at->format('d/m/Y H:i:s') }}</p>@if($audit->reason)<p>{{ __('Alasan:') }} {{ $audit->reason }}</p>@endif<details><summary>{{ __('Rincian perubahan') }}</summary><pre>{{ json_encode($audit->changes, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details></article>@empty<p>{{ __('Belum ada tindakan.') }}</p>@endforelse
            @endif
            @if(($tab === 'request' && $canEditDraft) || ($tab === 'cbe' && $canManage && $record->cbe && in_array($record->status, ['sourcing', 'quotations', 'evaluation'])))
            <form wire:submit="uploadAttachment" class="scm-item"><h3>{{ __($tab === 'cbe' ? 'Tambahkan lampiran CBE' : 'Tambahkan lampiran permintaan') }}</h3><div class="scm-grid">
                @if($tab === 'cbe')
                <x-scm.select model="attachmentTargetId" :label="__('Target lampiran')" :options="[$record->cbe->id => $record->cbe->number]" required />@endif
                <x-scm.field model="attachmentFile" :label="__('File lampiran PDF/JPG/PNG')" type="file" accept=".pdf,.jpg,.jpeg,.png" required :help="__('Maksimal sesuai batas unggahan SCM; file tersimpan privat.')" />
            </div><button type="submit" wire:loading.attr="disabled">{{ __('Unggah lampiran') }}</button></form>@endif
        </section>
        @endif
    @elseif($section === 'vendors' && $isScm)
        @include('filament.pages.scm-vendors')
    @elseif($section === 'settings' && $configure)
        @include('filament.pages.scm-settings')
    @endif
</div>
</x-filament-panels::page>
