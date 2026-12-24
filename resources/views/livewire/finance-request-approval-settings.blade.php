<div class="scm-workspace">
    @if($installed)
        @php($isVoucher = $kind === 'payment' && $loadedCompany === 'KPMOG')
        @if($isVoucher)
            <p>{{ __('PV dan Expense Report memakai penandatangan yang sama. Jika pemohon juga Acknowledged by, pengajuan langsung ke Approved by.') }}</p>
        @else
            <p>{{ __('Jika belum ada aturan yang sesuai, sistem memakai jalur SCM yang tersedia.') }}</p>
        @endif
        <p>{{ __('Untuk pemohon yang sama, aturan departemen didahulukan dari Semua departemen. Perubahan berlaku saat pengajuan berikutnya dikirim.') }}</p>
        @if($kind === 'reimbursement' && !$fixedCompany)
            <p>{{ __('Untuk reimbursement KPMOG, ER dan LPJ memakai aturan approval masing-masing.') }}
                @if($canConfigureLpj)<a href="{{ \App\Filament\Pages\MasterApproval::getUrl(['dokumen' => 'travel']) }}">{{ __('Buka aturan SPD / LPJ') }}</a>@endif
                <a href="{{ \App\Filament\Pages\MasterApproval::getUrl(['dokumen' => 'payment']) }}">{{ __('Buka Master Approval PV / ER') }}</a>
            </p>
        @endif
        <form wire:submit="save">
            @error('policy')
                <p class="scm-error" role="alert">{{ $message }}</p>
                <button type="button" wire:click="loadPolicy">{{ __('Muat ulang aturan') }}</button>
            @enderror
            @error('reviewers')<p class="scm-error" role="alert">{{ $message }}</p>@enderror
            @error('department')<p class="scm-error" role="alert">{{ $message }}</p>@enderror
            @error('requester_id')<p class="scm-error" role="alert">{{ $message }}</p>@enderror
            <fieldset wire:loading.attr="disabled">
                <legend>{{ $version ? __('Edit master approval') : __('Tambah master approval') }}</legend>
                <div class="scm-grid">
                    @if(count($companies) > 1)
                        <x-scm.select model="company" :label="__('Perusahaan')" :options="array_combine($companies, $companies)" live required />
                    @else
                        <div class="scm-field"><label for="finance-company">{{ __('Perusahaan') }}</label><input id="finance-company" value="{{ $loadedCompany }}" readonly></div>
                    @endif
                    <x-scm.select model="department" :label="__('Divisi / departemen')" :options="$departments" live required />
                    <x-scm.approval-requester model="requester" :options="$policyRequesters" :selected="$loadedRequester" live />
                </div>
                <div class="scm-grid" wire:key="finance-reviewers-{{ $loadedCompany }}-{{ $loadedDepartment }}-{{ $loadedRequester }}" role="group" aria-label="{{ __('Urutan approval :company', ['company' => $loadedCompany]) }}">
                    @foreach($steps as $index => $label)
                        <div class="scm-field">
                            <label for="finance-reviewer-{{ $index }}">{{ $label }}{{ $isVoucher ? ' by' : '' }} *</label>
                            <select id="finance-reviewer-{{ $index }}" wire:model="reviewers.{{ $index }}" required
                                @error('reviewers.'.$index) aria-invalid="true" aria-describedby="finance-reviewer-error-{{ $index }}" @enderror>
                                <option value="">{{ __('Pilih approver') }}</option>
                                @foreach($users as $user)
                                    @if($user->isActiveForAccess() || (int) ($reviewers[$index] ?? 0) === (int) $user->id)
                                        <option value="{{ $user->id }}" @disabled(! $user->isActiveForAccess())>{{ $user->name }}{{ $user->employee?->department ? ' · '.$user->employee->department->name : '' }}{{ $user->isActiveForAccess() ? '' : ' ('.__('nonaktif').')' }}</option>
                                    @endif
                                @endforeach
                            </select>
                            @error('reviewers.'.$index)<span id="finance-reviewer-error-{{ $index }}" class="scm-help" role="alert">{{ $message }}</span>@enderror
                        </div>
                    @endforeach
                </div>
                <div class="scm-actions"><x-filament::button type="submit" wire:loading.attr="disabled">{{ __('Simpan master approval') }}</x-filament::button></div>
            </fieldset>
        </form>
        <p role="status" wire:loading wire:target="save">{{ __('Menyimpan master approval...') }}</p>
        <div class="scm-scroll" role="region" aria-label="{{ __('Daftar master approval') }}" tabindex="0">
            <table>
                <thead><tr><th scope="col">{{ __('Perusahaan / divisi') }}</th><th scope="col">{{ __('Nama pemohon') }}</th>@foreach($steps as $label)<th scope="col">{{ $label }}{{ $isVoucher ? ' by' : '' }}</th>@endforeach<th scope="col">{{ __('Tindakan') }}</th></tr></thead>
                <tbody>
                    @forelse($rules as $rule)
                        <tr wire:key="finance-policy-{{ $rule->id }}">
                            <td>{{ $rule->company }}<br>{{ $departments[$rule->approval_department_id] ?? __('Departemen tidak tersedia') }}</td>
                            <td>{{ $policyRequesters[$rule->requester_id] ?? __('Akun tidak tersedia').' #'.$rule->requester_id }}</td>
                            @foreach($steps as $index => $label)
                                <td>{{ $users->get($rule->reviewersForSteps()[$index] ?? 0)?->name ?? __('Belum diatur') }}</td>
                            @endforeach
                            <td><div class="scm-actions"><button type="button" wire:click="editPolicy({{ $rule->approval_department_id }}, {{ $rule->requester_id }})" wire:loading.attr="disabled" aria-label="Edit {{ $rule->company }} {{ $departments[$rule->approval_department_id] ?? __('departemen') }}">Edit</button>
                                <button type="button" wire:click="deletePolicy({{ $rule->id }}, {{ $rule->version }})"
                                    wire:confirm="{{ __('Hapus aturan ini? Pengajuan berikutnya memakai aturan cadangan yang tersedia.') }}"
                                    wire:loading.attr="disabled" aria-label="{{ __('Hapus') }} {{ $rule->company }} {{ $departments[$rule->approval_department_id] ?? __('departemen') }}">{{ __('Hapus') }}</button>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($steps) + 3 }}">{{ __('Belum ada aturan khusus untuk dokumen ini.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <p role="alert">{{ __('Pengaturan approval belum tersedia. Hubungi administrator.') }}</p>
    @endif
</div>
