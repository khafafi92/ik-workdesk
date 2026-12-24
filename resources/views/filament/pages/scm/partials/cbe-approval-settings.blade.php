<div id="cbe-approval-settings">
    @php
        $cbeTeams = ['HO' => __('Procurement HO'), 'PROJECT' => 'SCM'];
        $cbeTypes = ['HO' => 'HO', 'PROJECT' => 'Project'];
    @endphp
    <p>{{ __('Tetapkan Acknowledged By dan Approved By pada akun yang berbeda. Isi Crosschecked By jika CBE perlu diperiksa sebelum persetujuan akhir.') }}</p>
    <p>{{ __('Jika pengaju juga ditunjuk sebagai Acknowledged By, sistem melewati tahap itu. Pengaju tidak dapat menjadi pemeriksa atau pemberi persetujuan akhir.') }}</p>
    <form wire:submit="saveCbeApprovalPolicy">
        <fieldset wire:loading.attr="disabled" wire:target="saveCbeApprovalPolicy">
            <legend>{{ $cbeApprovalPolicy['version'] ? __('Edit aturan CBE') : __('Tambah aturan CBE') }}</legend>
            <div class="scm-grid">
                <x-scm.select model="cbeApprovalPolicy.company" :label="__('Perusahaan')" :options="['APCA'=>'APCA', 'KPMOG'=>'KPMOG']" :disabled="$cbeApprovalPolicy['version'] > 0" required />
                <x-scm.select model="cbeApprovalPolicy.need_type" :label="__('Jenis kebutuhan')" :options="['HO' => 'HO — '.$cbeTeams['HO'], 'PROJECT' => 'Project — SCM']" :disabled="$cbeApprovalPolicy['version'] > 0" required />
                <p>{{ __('Prepared By mengikuti akun pengaju CBE. Procurement HO memproses kebutuhan HO dan SCM memproses kebutuhan Project.') }}</p>
                <x-scm.select model="cbeApprovalPolicy.acknowledger_id" label="Acknowledged By" :options="$approvalUsers" required />
                <x-scm.select model="cbeApprovalPolicy.crosschecker_id" label="Crosschecked By" :options="$approvalUsers" :placeholder="__('Opsional, lewati tahap ini')" />
                <x-scm.select model="cbeApprovalPolicy.approver_id" label="Approved By" :options="$approvalUsers" required />
            </div>
            <div class="scm-actions"><x-filament::button type="submit">{{ __('Simpan master approval') }}</x-filament::button><button type="button" wire:click="newCbeApprovalPolicy">{{ __('Master baru / batal edit') }}</button></div>
        </fieldset>
    </form>
    <p role="status" wire:loading wire:target="saveCbeApprovalPolicy">{{ __('Menyimpan aturan CBE...') }}</p>
    <div class="scm-scroll" role="region" aria-label="{{ __('Aturan CBE pada Master Approval') }}" tabindex="0">
        <table><thead><tr><th>{{ __('Perusahaan') }}</th><th>{{ __('Jenis kebutuhan') }}</th><th>Prepared By</th><th>Acknowledged By</th><th>Crosschecked By</th><th>Approved By</th><th>{{ __('Tindakan') }}</th></tr></thead><tbody>
        @forelse($cbeApprovalPolicies as $policy)
            <tr wire:key="cbe-rule-{{ $policy->id }}">
                <td>{{ $policy->company }}</td><td>{{ $cbeTypes[$policy->need_type] }}</td><td>{{ $cbeTeams[$policy->need_type] }}</td>
                <td>{{ $policy->acknowledger->name }}</td><td>{{ $policy->crosschecker?->name ?? '—' }}</td><td>{{ $policy->approver->name }}</td>
                <td>
                    <button type="button" wire:click="editCbeApprovalPolicy({{ $policy->id }})" aria-label="{{ __('Edit aturan CBE') }} {{ $policy->company }} {{ $cbeTypes[$policy->need_type] }}">Edit</button>
                    <button type="button" wire:click="deleteCbeApprovalPolicy({{ $policy->id }}, {{ $policy->version }})" wire:confirm="{{ __('Hapus aturan CBE :company? CBE yang telah diajukan tetap tersimpan; CBE baru memerlukan aturan baru.', ['company' => $policy->company.' '.$cbeTypes[$policy->need_type]]) }}" wire:loading.attr="disabled" wire:target="deleteCbeApprovalPolicy" aria-label="{{ __('Hapus aturan CBE') }} {{ $policy->company }} {{ $cbeTypes[$policy->need_type] }}">{{ __('Hapus') }}</button>
                </td>
            </tr>
        @empty<tr><td colspan="7">{{ __('Belum ada aturan CBE. Pilih perusahaan dan jenis kebutuhan untuk menambahkan aturan.') }}</td></tr>@endforelse
        </tbody></table>
    </div>
</div>
