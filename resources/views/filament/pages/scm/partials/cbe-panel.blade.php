@php
    $sheetEditing = $record->cbe?->status !== 'final';
    $chosen = $quotes->whereIn('id', $cbeForm['quotation_ids'] ?? []);
    $chosenCompanies = $chosen->map(fn ($quote) => \App\Services\Scm\VendorIdentity::companyKey($quote->candidate->vendor->name));
    $sheetRequest = $sheetEditing
        ? [...$record->toArray(), 'project_name' => $record->cbeProjectName(), 'department_name' => $record->department->name, 'needed_at' => $record->needed_at?->toDateString()]
        : $record->cbe->documentRequest();
    $sheetItems = $sheetEditing ? $record->items->toArray() : $record->cbe->snapshot['items'];
    $sheetQuotes = $sheetEditing ? $chosen->map(fn ($q) => [...$q->toArray(), 'vendor' => $q->candidate->vendor->toArray()])->values() : $record->cbe->snapshot['quotes'];
    $sheetNumber = $record->cbe?->number ?? 'CBE-'.$record->number;
    $sheetDate = $record->cbe?->date?->format('d/m/Y');
    $sheetSelectedVendor = $sheetEditing ? ($cbeForm['selected_vendor_id'] ?? null) : $record->cbe->selected_vendor_id;
    $sheetReason = $record->cbe?->selection_reason;
    $sheetComment = $record->cbe?->documentComment() ?? $record->notes ?? '';
    $sheetPreparedName = $sheetEditing ? auth()->user()->name : ($record->cbe->snapshot['prepared_by_name'] ?? null);
    $sheetCbeApprovals = $sheetEditing ? collect() : $record->cbe->approvals;
    $sheetVatPercent = $record->cbe?->vat_percent ?? (int) config('scm.cbe_vat_percent');
    if ($sheetEditing) {
        $comparison = \App\Services\Scm\CbeRecommendation::compare($sheetQuotes->all(), $sheetItems, $cbeForm['commercial_terms'] ?? [], $sheetVatPercent);
        $sheetQuotes = collect($comparison['quotes']);
        $priceRecommendation = $comparison['recommendation'];
    } else {
        $priceRecommendation = $record->cbe->snapshot['price_recommendation'] ?? null;
    }
@endphp
@if($sheetEditing)
    <p>Prepared By: {{ auth()->user()->name }} ({{ $record->need_type === 'HO' ? __('Procurement HO') : 'SCM' }}). {{ __('Gunakan tanda tangan profil Anda untuk menandatangani CBE.') }} <a href="{{ \App\Filament\Pages\SignatureProfile::getUrl() }}" target="_blank" rel="noopener">{{ __('Atur tanda tangan di profil (tab baru)') }}</a></p>
    @if($cbeRuleMissing)
        <p class="scm-error" role="status">{{ \App\Services\Scm\CbeApprovals::missingRuleMessage($record) }} {{ __('Draf tetap bisa disimpan.') }}</p>
    @endif
    <p class="scm-help">{{ __('Sistem melewati Acknowledged By jika pengaju juga bertugas di tahap itu. Crosschecked By hanya berlaku jika ada pemeriksa.') }}</p>
    <p>{{ __('Pilih satu penawaran dari masing-masing vendor, minimal tiga vendor. Pilih vendor pemenang dan isi REASON minimal 10 karakter.') }}</p>
    @if($chosen->pluck('currency')->unique()->count() > 1)<p class="scm-error" role="status">{{ __('Belum dapat dibandingkan: mata uang berbeda. Revisi penawaran agar menggunakan satu mata uang.') }}</p>@endif
    @if($chosenCompanies->unique()->count() < $chosen->count())<p class="scm-error" role="status">{{ __('Perusahaan yang sama hanya boleh muncul satu kali. Pilih satu versi penawaran per perusahaan.') }}</p>@endif
    <form wire:submit="saveCbe" class="scm-cbe-editor">
        <p class="scm-cbe-sr" role="status" wire:loading.delay wire:target="cbeForm">{{ __('Memperbarui perbandingan, diskon, dan PPN CBE...') }}</p>
        <fieldset><legend>{{ __('Versi penawaran yang dibandingkan') }}</legend>
            @forelse($quotes as $q)
                @php
                    $quoteSelected = $chosen->contains('id', $q->id);
                    $conflict = !$quoteSelected && $chosenCompanies->contains(\App\Services\Scm\VendorIdentity::companyKey($q->candidate->vendor->name));
                @endphp
                <label class="scm-check" wire:key="cbe-quotation-{{ $q->id }}"><input type="checkbox" wire:model.live="cbeForm.quotation_ids" value="{{ $q->id }}" @disabled($conflict)><span>{{ $q->candidate->vendor->name }} · {{ $q->number }} · {{ __('Versi') }} {{ $q->version }} · {{ \App\Services\Scm\Decimal::money($q->total_minor, $q->currency) }}@if($conflict)<span class="scm-help"> {{ __('· Perusahaan sudah dipilih. Batalkan pilihan sebelumnya untuk mengganti penawaran.') }}</span>@endif</span></label>
            @empty<p>{{ __('Belum ada penawaran. Masukkan quotation melalui tab Vendor & penawaran.') }}</p>@endforelse
        </fieldset>
        @if($quotes->isNotEmpty() && $chosen->isEmpty())<p role="status">{{ __('Belum ada penawaran yang dipilih. Centang versi penawaran untuk mengisi Summary of Bids.') }}</p>@endif
        @include('filament.pages.scm.partials.cbe-recommendation')
        @include('scm.partials.cbe-sheet')
        <div class="scm-actions">
            <x-filament::button type="submit" wire:loading.attr="disabled">{{ __('Simpan draft CBE') }}</x-filament::button>
            @if($missingVendorCount === 0)
                <button type="button" wire:click="finalizeCbe" wire:confirm="{{ __('Tanda tangani CBE sebagai Prepared By dan ajukan persetujuan? Isi CBE akan terkunci.') }}" wire:loading.attr="disabled">{{ __('Tanda tangani dan ajukan CBE') }}</button>
            @else
                <p class="scm-help">{{ __('CBE dapat diajukan setelah ada penawaran dari minimal tiga vendor berbeda.') }}</p>
            @endif
        </div>
    </form>
@else
    @if($priceRecommendation)@include('filament.pages.scm.partials.cbe-recommendation')@endif
    @if($record->cbe->approvals->contains(fn ($step) => $step->role === 'acknowledged' && $step->status === 'skipped'))<p role="status">{{ __('Acknowledged By dilewati karena pengaju sudah menandatangani Prepared By.') }}</p>@endif
    @php($nextCbeStep = app(\App\Services\Scm\CbeApprovals::class)->next($record->cbe))
    @include('scm.partials.cbe-sheet')
    @if($record->status === 'selected' && $nextCbeStep)
        @if(auth()->user()->isSystemAdministrator() || (int) $nextCbeStep->user_id === (int) auth()->id())
            @if((int) $nextCbeStep->user_id !== (int) auth()->id())<p>{{ __('Penugasan asli: :assigned. Tanda tangan menggunakan profil :name.', ['assigned' => $nextCbeStep->assigned_name, 'name' => auth()->user()->name]) }}</p>@endif
            <p>{{ __('Giliran Anda: :role.', ['role' => rtrim(\App\Services\Scm\CbeApprovals::LABELS[$nextCbeStep->role], ':')]) }} <a href="{{ \App\Filament\Pages\SignatureProfile::getUrl() }}" target="_blank" rel="noopener">{{ __('Atur tanda tangan di profil (tab baru)') }}</a></p>
            <button type="button" wire:click="signCbe" wire:confirm="{{ __('Tanda tangani CBE ini sesuai penugasan Anda?') }}" wire:loading.attr="disabled" wire:target="signCbe">{{ __('Tanda tangani sebagai') }} {{ rtrim(\App\Services\Scm\CbeApprovals::LABELS[$nextCbeStep->role], ':') }}</button>
            <p role="status" wire:loading wire:target="signCbe">{{ __('Menyimpan tanda tangan CBE...') }}</p>
        @else
            <p role="status">{{ __('Menunggu :name untuk :role.', ['name' => $nextCbeStep->assigned_name, 'role' => rtrim(\App\Services\Scm\CbeApprovals::LABELS[$nextCbeStep->role], ':')]) }}</p>
        @endif
    @endif
    <p>{{ __('Harga akhir:') }} {{ \App\Services\Scm\Decimal::money($record->cbe->final_minor, $record->cbe->snapshot['quotes'][0]['currency']) }}</p>
    <p><a href="{{ route('scm.print', $record->cbe) }}" target="_blank" rel="noopener">{{ __('Buka CBE untuk cetak / simpan PDF') }}</a></p>
    <p>{{ __('CBE final terkunci dan memakai snapshot penawaran serta profil vendor saat finalisasi. Versi') }} {{ $record->cbe->version }}.</p>
    @if($record->status === 'selected' && $record->cbe->approvals->isEmpty() && (int)$record->cbe->prepared_by === (int)auth()->id())
        <button type="button" wire:click="requestCbeApproval" wire:confirm="{{ __('Tanda tangani CBE lama ini sebagai Prepared By dan ajukan kepada penandatangan pada master saat ini? Harga dan snapshot tetap terkunci.') }}" wire:loading.attr="disabled">{{ __('Tanda tangani dan ajukan persetujuan CBE lama') }}</button>
    @endif
    @if($record->status === 'selected' && app(\App\Services\Scm\CbeApprovals::class)->complete($record->cbe))<x-filament::button wire:click="startLegal">{{ __('Mulai pengumpulan legalitas') }}</x-filament::button>
    @elseif($record->status === 'selected')<p role="status">{{ __('Menunggu kelengkapan tanda tangan CBE sebelum pengumpulan legalitas.') }}</p>@endif
@endif
@foreach($cbeAttachments as $file)<p><a href="{{ route('scm.download', $file) }}">{{ __('Lampiran CBE:') }} {{ $file->original_name }}</a></p>@endforeach
