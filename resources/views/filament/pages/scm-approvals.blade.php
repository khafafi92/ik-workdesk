<x-filament-panels::page>
@vite('resources/css/scm.css')
<div class="scm-workspace">
    @if($isSuperuser)<p class="scm-help">{{ __('Akses superuser: Anda dapat menjalankan penugasan seluruh pengguna sesuai urutan proses. Tindakan dan tanda tangan tercatat sebagai') }} {{ auth()->user()->name }}.</p>@endif
    <nav class="scm-actions ik-list-tabs" aria-label="{{ __('Dokumen persetujuan') }}">
        <button type="button" wire:click="switchDocument('PRSR')" @if($documentType === 'PRSR') aria-current="page" @endif>PR/SR</button>
        <button type="button" wire:click="switchDocument('CBE')" @if($documentType === 'CBE') aria-current="page" @endif>CBE</button>
    </nav>
    @if($documentType === 'CBE')
        @include('filament.pages.scm.partials.cbe-approval-inbox')
    @else
    <p role="status" wire:loading.delay wire:target="decide">{{ __('Menyimpan keputusan persetujuan. Mohon tunggu...') }}</p>
    @if($errors->any())<div class="scm-error" role="alert"><h2>{{ __('Periksa persetujuan') }}</h2><ul>@foreach($errors->all() as $error)<li>{{ __($error) }}</li>@endforeach</ul></div>@endif
    @if($record)
        <header class="scm-heading"><h2>{{ $record->number }}</h2><button type="button" wire:click="closeRequest">{{ __('Kembali ke daftar') }}</button></header>
        <p>{{ __($statuses[$record->displayStatus()]) }}.</p>
        @include('filament.pages.scm.partials.request-routing', ['routingEditing' => false])
        @include('filament.pages.scm.partials.request-sheet', ['sheetEditing' => false])
        @include('filament.pages.scm.partials.approval-progress')
        @if($nextApproval && ($isSuperuser || (int) $nextApproval->user_id === (int) auth()->id()))
            <section class="scm-panel"><h2>{{ $isSuperuser && (int) $nextApproval->user_id !== (int) auth()->id() ? __('Tindakan Superuser') : __('Giliran Anda') }}: {{ __(\App\Services\Scm\Approvals::ROLE_LABELS[$nextApproval->role]) }}</h2>
                @if($isSuperuser && (int) $nextApproval->user_id !== (int) auth()->id())<p>{{ __('Penugasan asli: :assigned. Tanda tangan menggunakan profil :name.', ['assigned' => $nextApproval->user->name, 'name' => auth()->user()->name]) }}</p>@endif
                <p>{{ __('Periksa isi dan lampiran permintaan sebelum memberikan keputusan.') }} <a href="{{ \App\Filament\Pages\SignatureProfile::getUrl() }}" target="_blank" rel="noopener">{{ __('Atur tanda tangan di profil (tab baru)') }}</a>.</p>
                <fieldset wire:loading.attr="disabled" wire:target="decide"><legend class="scm-sheet-sr">{{ __('Keputusan persetujuan') }}</legend>
                    <div class="scm-actions"><x-filament::button wire:click="decide({{ $nextApproval->id }}, 'sign')">{{ __('Tanda tangani') }} {{ __(\App\Services\Scm\Approvals::ROLE_LABELS[$nextApproval->role]) }}</x-filament::button>
                    @if($nextApproval->allowsDecision('skip'))<button type="button" wire:click="decide({{ $nextApproval->id }}, 'skip')">{{ __('Lewati Crosschecked by') }}</button>@endif</div>
                    <x-scm.field model="returnReason" :label="__('Alasan keputusan')" multiline :help="__('Isi 10–3.000 karakter untuk meminta revisi atau menolak. Kosongkan saat menandatangani.')" />
                    <div class="scm-actions">
                        @if($nextApproval->allowsDecision('return'))
                            <button type="button" wire:click="decide({{ $nextApproval->id }}, 'return')">{{ __('Kembalikan ke pembuat untuk revisi') }}</button>
                        @endif
                        @if($nextApproval->allowsDecision('reject'))
                            <button type="button" wire:click="decide({{ $nextApproval->id }}, 'reject')" wire:confirm="{{ __('Tolak pengajuan :number? Putaran ini berakhir. Pembuat dapat memperbaiki dan mengajukan ulang.', ['number' => $record->number]) }}">{{ __('Tolak pengajuan') }}</button>
                        @endif
                    </div>
                </fieldset>
            </section>
        @elseif($nextApproval)
            <p role="status">{{ __('Menunggu :role oleh :name. Tombol keputusan tersedia saat giliran Anda.', ['role' => __(\App\Services\Scm\Approvals::ROLE_LABELS[$nextApproval->role]), 'name' => $nextApproval->user->name]) }}</p>
        @endif
        <section class="scm-panel"><h2>{{ __('Lampiran permintaan') }}</h2>@forelse($record->attachments as $file)<a href="{{ route('scm.download', $file) }}">{{ __('Unduh') }} {{ $file->original_name }}</a>@empty<p>{{ __('Belum ada lampiran permintaan.') }}</p>@endforelse</section>
    @else
        <section class="scm-panel ik-list-section"><h2>{{ __('Persetujuan PR/SR') }}</h2>
            <p>{{ __('Kolom giliran menunjukkan permintaan yang dapat Anda putuskan sekarang. Riwayat penugasan tetap tersedia setelah persetujuan selesai.') }}</p>
            <div class="scm-scroll ik-list-table" role="region" aria-label="{{ __('Daftar persetujuan PR/SR') }}" tabindex="0"><table><thead><tr><th>{{ __('Permintaan') }}</th><th>{{ __('Pembuat') }}</th><th>{{ __('Alur persetujuan') }}</th><th>Status</th><th>{{ __('Giliran') }}</th><th>{{ __('Tindakan') }}</th></tr></thead><tbody>
                @forelse($records as $r)
                    @php($turn = app(\App\Services\Scm\Approvals::class)->next($r))
                    <tr wire:key="approval-list-{{ $r->id }}">
                        <td><span class="ik-board-task-no">{{ $r->number }}</span><br>{{ $r->title }}</td>
                        <td>{{ $r->requester->name }}</td>
                        <td>{{ __(\App\Services\Scm\ApprovalPolicies::NEED_TYPES[$r->need_type ?? 'HO']) }}@unless($r->approval_outcome)<br>Approved by: {{ $r->approvals->where('round', $r->approval_round)->firstWhere('role', 'approved')?->user?->name ?? __('Belum ditetapkan') }}@endunless</td>
                        <x-scm.request-status-cell :status="$r->displayStatus()">{{ __($statuses[$r->displayStatus()]) }}</x-scm.request-status-cell>
                        <td>{{ $turn ? ($isSuperuser || (int) $turn->user_id === (int) auth()->id() ? __('Giliran Anda') : __('Menunggu :name', ['name' => $turn->user->name])) : __('Tidak ada keputusan tertunda') }}</td>
                        <td><button type="button" wire:click="open({{ $r->id }})">{{ __('Periksa permintaan') }}</button></td>
                    </tr>
                @empty<tr><td colspan="6">{{ __('Belum ada PR/SR yang ditugaskan kepada Anda.') }}</td></tr>@endforelse
            </tbody></table></div>{{ $records->links() }}
        </section>
    @endif
    @endif
</div>
</x-filament-panels::page>
