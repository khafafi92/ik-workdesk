@if($errors->any())<div class="scm-error" role="alert">{{ __($errors->first()) }}</div>@endif
<section class="scm-panel">
    <h2>{{ __('Persetujuan CBE') }}</h2>
    <p>{{ __('Urutan tanda tangan CBE adalah Prepared By, Acknowledged By, Crosschecked By jika ditetapkan, lalu Approved By.') }}</p>
    <p>{{ __('Sistem melewati Acknowledged By jika pengaju juga bertugas di tahap itu.') }}</p>
    <p>{{ __('Sebelum menandatangani, unggah gambar tanda tangan Anda sendiri.') }} <a href="{{ \App\Filament\Pages\SignatureProfile::getUrl() }}" target="_blank" rel="noopener">{{ __('Atur tanda tangan di profil (tab baru)') }}</a></p>
    <div class="scm-scroll ik-list-table" role="region" aria-label="{{ __('Daftar persetujuan CBE') }}" tabindex="0">
        <table><thead><tr><th>CBE</th><th>PR/SR</th><th>{{ __('Penandatangan berikutnya') }}</th><th>{{ __('Tindakan') }}</th></tr></thead><tbody>
        @forelse($records as $row)
            @php($pending = $row->approvals->firstWhere('status', 'pending'))
            <tr><td>{{ $row->number }}</td><td>{{ $row->request->number }}</td><td>{{ $pending ? $pending->assigned_name.' ('.rtrim(\App\Services\Scm\CbeApprovals::LABELS[$pending->role], ':').')' : __('Persetujuan lengkap') }}</td><td><button type="button" wire:click="openCbe({{ $row->id }})">{{ __('Periksa CBE') }} {{ $row->number }}</button></td></tr>
        @empty<tr><td colspan="4">{{ __('Belum ada CBE yang ditugaskan kepada akun kamu.') }}</td></tr>@endforelse
        </tbody></table>
    </div>
    {{ $records->links() }}
</section>
@if($cbe)
    <section class="scm-panel" wire:key="cbe-approval-{{ $cbe->id }}">
        <h2>{{ $cbe->number }}</h2>
        @if($cbe->approvals->contains(fn ($step) => $step->role === 'acknowledged' && $step->status === 'skipped'))<p role="status">{{ __('Acknowledged By dilewati karena pengaju sudah menandatangani Prepared By.') }}</p>@endif
        @include('scm.partials.cbe-sheet', ['sheetEditing' => false, 'sheetRequest' => $cbe->documentRequest(), 'sheetItems' => $cbe->snapshot['items'], 'sheetQuotes' => $cbe->snapshot['quotes'], 'sheetNumber' => $cbe->number, 'sheetDate' => $cbe->date->format('d/m/Y'), 'sheetSelectedVendor' => $cbe->selected_vendor_id, 'sheetReason' => $cbe->selection_reason, 'sheetComment' => $cbe->documentComment(), 'sheetPreparedName' => $cbe->snapshot['prepared_by_name'] ?? null, 'sheetCbeApprovals' => $cbe->approvals])
        @if($nextStep && ($isSuperuser || (int)$nextStep->user_id === (int)auth()->id()))
            @if($isSuperuser && (int)$nextStep->user_id !== (int)auth()->id())<p>{{ __('Penugasan asli: :assigned. Tanda tangan menggunakan profil :name.', ['assigned' => $nextStep->assigned_name, 'name' => auth()->user()->name]) }}</p>@endif
            <button type="button" wire:click="signCbe" wire:confirm="{{ __('Tanda tangani CBE ini sesuai penugasan kamu?') }}" wire:loading.attr="disabled">{{ __('Tanda tangani sebagai') }} {{ rtrim(\App\Services\Scm\CbeApprovals::LABELS[$nextStep->role], ':') }}</button>
        @elseif($nextStep)<p role="status">{{ __('Menunggu :name untuk :role.', ['name' => $nextStep->assigned_name, 'role' => rtrim(\App\Services\Scm\CbeApprovals::LABELS[$nextStep->role], ':')]) }}</p>
        @elseif(app(\App\Services\Scm\CbeApprovals::class)->complete($cbe))<p role="status">{{ __('Persetujuan CBE sudah lengkap.') }}</p>
        @else<p role="status">{{ __('Persetujuan CBE belum lengkap. Buka ulang pengadaan untuk memeriksa penugasannya.') }}</p>@endif
        <p role="status" wire:loading wire:target="signCbe">{{ __('Menyimpan tanda tangan CBE...') }}</p>
        <a href="{{ route('scm.print', $cbe) }}" target="_blank" rel="noopener">{{ __('Buka CBE untuk cetak / simpan PDF') }}</a>
    </section>
@endif
