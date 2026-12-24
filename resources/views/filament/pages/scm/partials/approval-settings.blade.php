<section class="scm-panel" id="master-approval" aria-label="Master Approval">
    @php
        $travelSelected = $configureTravel && isset(\App\Filament\Pages\TravelApprovalRules::DOCUMENTS[$approvalDocument]);
    @endphp
    @if($configure && ! $travelSelected)
        <x-scm.approval-document :scm="true" :travel="$configureTravel" />
    @endif
    @if($travelSelected || ! $configure)
        <div x-on:switch-approval-document="$wire.set('approvalDocument', $event.detail.document)">
            @livewire(\App\Filament\Pages\TravelApprovalRules::class, ['embedded' => true, 'approvalDocument' => $approvalDocument], key('scm-travel-approval-'.$approvalDocument))
        </div>
    @elseif($approvalDocument === 'CBE')
        @include('filament.pages.scm.partials.cbe-approval-settings')
    @elseif(in_array($approvalDocument, ['PO', 'SO'], true))
        <p>{{ __('PO dan SO memakai penandatangan yang sama. Perubahan berlaku untuk pesanan barang dan jasa.') }}</p>
        @include('filament.pages.scm.partials.po-approval-settings')
    @elseif($approvalDocument === 'BUDGET')
        @include('filament.pages.scm.partials.budget-approval-settings')
    @elseif(isset(\App\Filament\Pages\MasterApproval::FINANCE_APPROVAL_DOCUMENTS[$approvalDocument]))
        @php
            [$kind, $company, $label] = \App\Filament\Pages\MasterApproval::FINANCE_APPROVAL_DOCUMENTS[$approvalDocument];
        @endphp
        <livewire:finance-request-approval-settings :kind="$kind" :fixed-company="$company" :key="'scm-approval-'.$approvalDocument" />
    @else
    <p>{{ __('Atur penandatangan per perusahaan, divisi, jenis kebutuhan, dan PR/SR. Kebutuhan HO dan Project memakai master terpisah. CBO hanya untuk HO.') }}</p>
    <p class="scm-help">{{ __('Perubahan berlaku untuk pengajuan baru dan pengajuan ulang. PR/SR yang sedang menunggu persetujuan tetap mengikuti penugasan dan kewenangan saat diajukan.') }}</p>
    <form wire:submit="saveApprovalPolicy">
        <fieldset wire:loading.attr="disabled" wire:target="saveApprovalPolicy,editApprovalPolicy">
            <legend>{{ ($approvalPolicy['version'] ?? 0) ? __('Edit master approval') : __('Tambah master approval') }}</legend>
            <div class="scm-grid scm-approval-scope">
                <x-scm.select model="approvalPolicy.company" :label="__('Perusahaan')" :options="['APCA'=>'APCA','KPMOG'=>'KPMOG']" :disabled="($approvalPolicy['version'] ?? 0) > 0" required />
                <x-scm.select model="approvalPolicy.department_id" :label="__('Divisi / departemen')" :options="$departments" :disabled="($approvalPolicy['version'] ?? 0) > 0" required />
                <x-scm.select model="approvalPolicy.need_type" :label="__('Jenis kebutuhan')" :options="array_map('__', \App\Services\Scm\ApprovalPolicies::NEED_TYPES)" :live="true" :disabled="($approvalPolicy['version'] ?? 0) > 0" required />
                <x-scm.approval-requester model="approvalPolicy.requester_id" :options="$policyRequesters" :selected="$approvalPolicy['requester_id'] ?? 0" :locked="($approvalPolicy['version'] ?? 0) > 0" />
            </div>
            @php
                $signerFields = ['supervised' => 'supervisor_id', 'acknowledged' => 'acknowledger_id', 'crosschecked' => 'crosschecker_id', 'approved' => 'approver_id'];
                $decisionOptions = array_map('__', \App\Services\Scm\ApprovalPolicies::DECISION_MODES);
            @endphp
            <div class="scm-approval-stages">
                <p class="scm-help">{{ __('Pilih pejabat untuk mengaktifkan kewenangannya. Semua pejabat dapat menandatangani saat gilirannya. Approved by wajib diisi.') }}</p>
                <div class="scm-approval-columns scm-approval-head" aria-hidden="true">
                    <span>{{ __('Tahap') }}</span><span>{{ __('Nama pejabat') }}</span><span>{{ __('Kewenangan selain tanda tangan') }}</span>
                </div>
                @foreach($signerFields as $role => $field)
                    @php
                        $stage = __(\App\Services\Scm\Approvals::ROLE_LABELS[$role]);
                        $assigned = filled($approvalPolicy[$field] ?? null);
                    @endphp
                    <div class="scm-approval-columns scm-approval-stage" role="group" aria-labelledby="scm-stage-{{ $role }}" wire:key="scm-stage-{{ $role }}">
                        <strong id="scm-stage-{{ $role }}">{{ $stage }}{{ $role === 'approved' ? ' *' : '' }}</strong>
                        <x-scm.select :model="'approvalPolicy.'.$field" :label="__('Nama pejabat')" :options="$policyUsers"
                            :placeholder="__('Pilih pejabat')" :live="true" :required="$role === 'approved'" />
                        <div class="scm-field" wire:key="scm-decision-{{ $role }}-{{ $assigned ? 'enabled' : 'disabled' }}">
                            <label for="scm-approvalPolicy-decision_modes-{{ $role }}">{{ __('Kewenangan selain tanda tangan') }}</label>
                            <select id="scm-approvalPolicy-decision_modes-{{ $role }}" @if($assigned) wire:model="approvalPolicy.decision_modes.{{ $role }}" required @else disabled @endif>
                                @if($assigned)
                                    @foreach($decisionOptions as $value => $text)
                                        <option value="{{ $value }}">{{ $text }}</option>
                                    @endforeach
                                @else
                                    <option value="">{{ __('Pilih pejabat dahulu') }}</option>
                                @endif
                            </select>
                        </div>
                        @if($role === 'crosschecked' && $assigned)
                            <div class="scm-approval-crosscheck">
                                <x-scm.select model="approvalPolicy.crosscheck_mode" :label="__('Ketentuan Crosschecked by')" :options="array_map('__', \App\Services\Scm\ApprovalPolicies::CROSSCHECK_MODES)" required />
                            </div>
                        @endif
                    </div>
                @endforeach
                <p class="scm-help">{{ __('Persetujuan SPV hanya tercatat di sistem. Pejabat wajib memberi alasan saat meminta revisi atau menolak. Pembuat dapat memperbaiki dan mengajukan ulang.') }}</p>
            </div>
            @if($approvalPolicy['need_type'] === 'HO')
                <x-scm.check model="approvalPolicy.require_ho_cbo" :label="__('Wajibkan persetujuan CBO')" />
                <p class="scm-help">{{ __('Jika dicentang, pilih CBO pada Crosschecked by atau Approved by. Untuk alur tanpa CBO, hapus centang dan pastikan CBO tidak dipilih sebagai penandatangan.') }}</p>
            @endif
            <x-scm.check model="approvalPolicy.use_amount_escalation" :label="__('Approved by berbeda untuk pengajuan di atas Rp5 juta')" :live="true" />
            @if($approvalPolicy['use_amount_escalation'] ?? false)
                <x-scm.select model="approvalPolicy.high_approver_id" :label="__('Approved by untuk pengajuan di atas Rp5 juta')" :options="$policyUsers" :help="__('Kewenangan mengikuti baris Approved by. Pengajuan di atas Rp5 juta ditahan sampai pejabat ini ditetapkan.')" />
            @endif
            @if($approvalPolicyError)<p class="scm-error" role="alert">{{ $approvalPolicyError }}</p>@endif
            <div class="scm-actions"><x-filament::button type="submit" wire:loading.attr="disabled">{{ __('Simpan master approval') }}</x-filament::button><button type="button" wire:click="newApprovalPolicy">{{ __('Master baru / batal edit') }}</button></div>
        </fieldset>
    </form>
    <p role="status" wire:loading wire:target="saveApprovalPolicy">{{ __('Menyimpan master approval...') }}</p>
    <p role="status" wire:loading wire:target="editApprovalPolicy">{{ __('Membuka master approval...') }}</p>
    <p class="scm-help">{{ __('Untuk pemohon yang sama, aturan khusus PR atau SR didahulukan dari aturan PR dan SR. Jika pemohon juga Acknowledged by, sistem melewati tahap itu.') }}</p>
    <div class="scm-scroll" role="region" aria-label="{{ __('Daftar master approval') }}" tabindex="0">
        <table><thead><tr><th>{{ __('Perusahaan / divisi') }}</th><th>{{ __('Kebutuhan / form') }}</th><th>{{ __('Nama pemohon') }}</th><th>SPV</th><th>Acknowledged by</th><th>Crosschecked by</th><th>Approved by</th><th>{{ __('Tindakan') }}</th></tr></thead><tbody>
        @forelse($approvalPolicies as $policy)
            <tr><td>{{ $policy->company }}<br>{{ $policy->department->name }}</td><td>{{ __(\App\Services\Scm\ApprovalPolicies::NEED_TYPES[$policy->need_type]) }}<br>{{ __(\App\Services\Scm\ApprovalPolicies::KINDS[$policy->request_kind]) }}
                @if($policy->need_type === 'HO')<br>{{ ($policy->require_ho_cbo ?? true) ? __('CBO wajib') : __('CBO tidak wajib') }}@endif</td>
                <td>{{ $policyRequesters[$policy->requester_id] ?? __('Akun tidak tersedia').' #'.$policy->requester_id }}</td>
                <td>{{ $policy->supervisor?->name ?? __('Kosong') }}</td><td>{{ $policy->acknowledger?->name ?? __('Kosong') }}</td>
                <td>{{ $policy->crosschecker?->name ?? __('Kosong') }}@if($policy->crosschecker)<br>{{ __(\App\Services\Scm\ApprovalPolicies::CROSSCHECK_MODES[$policy->crosscheck_mode]) }}@endif</td>
                <td>{{ $policy->approver->name }}@if($policy->use_amount_escalation)<br>{{ __('Di atas Rp5 juta:') }} {{ $policy->highApprover?->name ?? __('belum ditetapkan') }}@endif</td>
                <td><button type="button" wire:click="editApprovalPolicy({{ $policy->id }})" wire:loading.attr="disabled" wire:target="editApprovalPolicy" aria-label="Edit {{ $policy->company }} {{ $policy->department->name }} {{ $policy->need_type }} {{ $policy->request_kind }}">Edit</button> <button type="button" wire:click="copyApprovalPolicy({{ $policy->id }})" aria-label="{{ __('Salin master #') }}{{ $policy->id }}">{{ __('Salin') }}</button> <button type="button" wire:click="deleteApprovalPolicy({{ $policy->id }}, {{ $policy->version }})" wire:confirm="{{ __('Hapus master approval ini? Pengajuan baru akan memakai aturan lain yang sesuai atau memerlukan master baru. Pengajuan yang sudah berjalan tetap tersimpan.') }}" wire:loading.attr="disabled" wire:target="deleteApprovalPolicy" aria-label="{{ __('Hapus master') }} {{ $policy->company }} {{ $policy->department->name }} {{ $policy->need_type }} {{ $policy->request_kind }}">{{ __('Hapus') }}</button></td></tr>
        @empty<tr><td colspan="8">{{ __('Belum ada master approval. Tambahkan aturan HO atau Project untuk divisi yang akan mengajukan PR/SR.') }}</td></tr>@endforelse
        </tbody></table>
    </div>
    @endif
</section>
