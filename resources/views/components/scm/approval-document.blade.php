@props(['scm', 'travel'])
@php($id = $scm ? 'scm-approvalDocument' : 'travel-approvalDocument')
<div class="scm-field">
    <label for="{{ $id }}">{{ __('Dokumen persetujuan') }}</label>
    <select id="{{ $id }}" wire:model.live="approvalDocument" wire:loading.attr="disabled">
        @if($scm)
            <optgroup label="{{ __('Pengadaan') }}">
                @foreach(\App\Filament\Pages\MasterApproval::REQUEST_DOCUMENTS as $key => $kind)
                    <option value="{{ $key }}">{{ __(\App\Services\Scm\ApprovalPolicies::KINDS[$kind]) }}</option>
                @endforeach
                <option value="CBE">CBE</option>
                <option value="PO">PO</option>
                <option value="SO">SO (Service Order)</option>
            </optgroup>
        @endif
        @if($travel)
            <optgroup label="{{ __('Business Travel') }}">
                @foreach(\App\Filament\Pages\TravelApprovalRules::DOCUMENTS as $key => $kind)
                    <option value="{{ $key }}">{{ $kind === 'ALL' ? __('SPD dan LPJ') : $kind }}</option>
                @endforeach
            </optgroup>
        @endif
        @if($scm)
            <optgroup label="{{ __('Finance') }}">
                @foreach(\App\Filament\Pages\MasterApproval::FINANCE_APPROVAL_DOCUMENTS as $key => [$kind, $company, $label])
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
                <option value="BUDGET">{{ __('Kelebihan anggaran') }}</option>
            </optgroup>
        @endif
    </select>
</div>
