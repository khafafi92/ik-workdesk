<div>
    @if(! $poApprovalAvailable)
    <p class="scm-error" role="alert">{{ __('Master Approval PO belum dipasang atau diperbarui di database. Hubungi administrator database untuk menjalankan migrasi PO.') }}</p>
    @else
    <p>{{ __('Atur dua penandatangan buyer per perusahaan. PO dicetak dan ditandatangani basah.') }}</p>
    <form wire:submit="savePoApprovalPolicy">
        <fieldset wire:loading.attr="disabled" wire:target="savePoApprovalPolicy">
            <legend>{{ $poApprovalPolicy['version'] ? __('Edit aturan PO / SO') : __('Tambah aturan PO / SO') }}</legend>
            <div class="scm-grid">
                <x-scm.select model="poApprovalPolicy.company" :label="__('Perusahaan')" :options="['APCA'=>'APCA', 'KPMOG'=>'KPMOG']" :disabled="$poApprovalPolicy['version'] > 0" required />
                <x-scm.select model="poApprovalPolicy.buyer_id" :label="__('Penandatangan buyer pertama')" :options="$poPolicyUsers" required />
                <x-scm.field model="poApprovalPolicy.buyer_position" :label="__('Jabatan penandatangan pertama')" />
                <x-scm.select model="poApprovalPolicy.second_buyer_id" :label="__('Penandatangan buyer kedua')" :options="$poPolicyUsers" required />
                <x-scm.field model="poApprovalPolicy.second_buyer_position" :label="__('Jabatan penandatangan kedua')" />
            </div>
            <div class="scm-actions"><x-filament::button type="submit">{{ __('Simpan aturan PO / SO') }}</x-filament::button><button type="button" wire:click="newPoApprovalPolicy">{{ __('Aturan baru / batal edit') }}</button></div>
        </fieldset>
    </form>
    <div class="scm-scroll" role="region" aria-label="{{ __('Daftar Master Approval PO / SO') }}" tabindex="0"><table><thead><tr><th>{{ __('Perusahaan') }}</th><th>{{ __('Penandatangan pertama') }}</th><th>{{ __('Penandatangan kedua') }}</th><th>{{ __('Tindakan') }}</th></tr></thead><tbody>
        @forelse($poApprovalPolicies as $policy)<tr><td>{{ $policy->company }}</td><td>{{ $policy->buyer->name }}<br>{{ $policy->buyer_position ?: '-' }}</td><td>{{ $policy->secondBuyer?->name ?? __('Belum diatur') }}<br>{{ $policy->second_buyer_position ?: '-' }}</td><td><button type="button" wire:click="editPoApprovalPolicy({{ $policy->id }})">Edit {{ $policy->company }}</button></td></tr>
        @empty<tr><td colspan="4">{{ __('Belum ada aturan PO / SO.') }}</td></tr>@endforelse
    </tbody></table></div>
    @endif
</div>
