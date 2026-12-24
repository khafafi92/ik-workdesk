@if($routingEditing)
<fieldset class="scm-request-routing" wire:loading.attr="disabled" wire:target="saveDraft,signPrepared">
    <legend>{{ __('Alur persetujuan') }}</legend>
    <div class="scm-grid">
        <x-scm.select model="draft.finance_budget_line_id" :label="__('Peruntukan anggaran')" :options="$budgetLineOptions" :live="true" :placeholder="__('Pilih peruntukan')" />
    </div>
    @if(($budgetLine ?? null) && ($budgetUsage ?? null))
        <p class="scm-help" role="status">{{ __('Anggaran :budget. Terpakai dan komitmen :used. Sisa :remaining. Nilai ini tidak masuk ke form cetak.', [
            'budget' => \App\Services\Scm\Decimal::money($budgetLine->amount_minor, $budgetLine->scope->budget->currency),
            'used' => \App\Services\Scm\Decimal::money($budgetUsage['used_minor'], $budgetLine->scope->budget->currency),
            'remaining' => \App\Services\Scm\Decimal::money($budgetUsage['available_minor'], $budgetLine->scope->budget->currency),
        ]) }}</p>
    @elseif($budgetLineOptions ?? null)
        <p class="scm-help" role="status">{{ __('Pilih peruntukan untuk melihat sisa anggaran. PR/SR menjadi komitmen saat PO dibuat.') }}</p>
    @else
        <p class="scm-help" role="status">{{ __('Belum ada alokasi anggaran untuk divisi dan kebutuhan ini. Hubungi Finance untuk menyiapkan master anggaran.') }}</p>
    @endif
    <p>{{ __('Jenis kebutuhan') }}: <strong>{{ __(\App\Services\Scm\ApprovalPolicies::NEED_TYPES[$draft['need_type'] ?? 'HO'] ?? 'Tidak valid') }}</strong>. {{ __('Jenis kebutuhan mengikuti nomor yang sudah diterbitkan.') }}</p>
    <label class="scm-check"><input type="checkbox" wire:model.live="draft.requires_cbo3" aria-describedby="scm-routing-help"><span>{{ __('Pengajuan di atas Rp5 juta') }}</span></label>
    <p id="scm-routing-help" class="scm-help" role="status">
        @if($routingIssue ?? null)
            <span role="alert">{{ __($routingIssue) }}</span>
        @elseif(($routingPlan['is_custom'] ?? false))
            @if($routingPlan['supervisor']){{ __('Persetujuan SPV') }}: {{ $routingPlan['supervisor']->name }}.@endif
            @if($routingPlan['acknowledger'])Acknowledged by: {{ $routingPlan['acknowledger']->name }}.@endif
            @if($routingPlan['crosschecker'])Crosschecked by: {{ $routingPlan['crosschecker']->name }}.@endif
            Approved by: {{ $routingPlan['approver']->name }}.
        @elseif(($draft['need_type'] ?? 'HO') === 'PROJECT')
            {{ __('Pengajuan mengikuti master approval Project; CBO tidak terlibat.') }}
        @elseif($draft['requires_cbo3'] ?? false)
            {{ __('CBO wajib mengisi Crosschecked by, lalu Approved by oleh :name.', ['name' => $approvalTarget ?? 'COO 3']) }}
            @if(!$approvalTarget){{ __('Penandatangan COO 3 belum ditetapkan untuk perusahaan dan departemen ini.') }}@endif
        @else
            {{ __('Persetujuan sampai CBO; tidak diteruskan ke COO 3.') }}
        @endif
    </p>
</fieldset>
@elseif($record->approval_scope === 'HO')
<p class="scm-help">{{ __('Jenis kebutuhan') }}: {{ __(\App\Services\Scm\ApprovalPolicies::NEED_TYPES[$record->need_type ?? 'HO']) }}.
    @if($record->need_type === 'PROJECT' && $record->projectNumbering)Project: {{ $record->projectNumbering->code }} - {{ $record->projectNumbering->name }}.@endif
    @if($finalStep = $record->approvals->where('round', $record->approval_round)->whereIn('status', ['pending', 'signed'])->firstWhere('role', 'approved'))Approved by: {{ $finalStep->user->name }}.@endif
</p>
@if(($budgetLine ?? null) && ($budgetUsage ?? null))
    <p class="scm-help" role="status">{{ __('Alokasi :budget. Terpakai dan komitmen :used. Sisa :remaining. Rincian anggaran hanya tampil di WorkDesk, tidak di form cetak.', [
        'budget' => \App\Services\Scm\Decimal::money($budgetLine->amount_minor, $budgetLine->scope->budget->currency),
        'used' => \App\Services\Scm\Decimal::money($budgetUsage['used_minor'], $budgetLine->scope->budget->currency),
        'remaining' => \App\Services\Scm\Decimal::money($budgetUsage['available_minor'], $budgetLine->scope->budget->currency),
    ]) }}</p>
@endif
@endif
