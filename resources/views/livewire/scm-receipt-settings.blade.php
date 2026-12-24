<section id="master-penerima" class="scm-panel" aria-labelledby="receipt-settings-title">
    <h2 id="receipt-settings-title">{{ __('Master Penerima Pengadaan') }}</h2>
    <p>{{ __('Penerima memproses PR dan SR yang sudah disetujui dari semua departemen. Atasan hanya memantau. Perubahan berlaku untuk permintaan yang belum diterima.') }}</p>
    <p class="scm-help">{{ __('Jika nama belum muncul, periksa izin Purchasing Officer untuk HO atau izin SCM sesuai perusahaan untuk Project. Aturan nonaktif menahan penerimaan.') }}</p>
    @foreach($options as $key => $people)
        @php
            [$company, $needType] = explode('-', $key);
            $scope = $company.' · '.($needType === 'PROJECT' ? 'Project' : 'HO');
        @endphp
        <form wire:key="receipt-{{ $key }}" wire:submit="save('{{ $key }}')" class="scm-item">
            <fieldset wire:loading.attr="disabled">
                <legend>{{ $scope }}</legend>
                <div class="scm-grid scm-approval-scope">
                    @foreach(['receiver_id' => __('Penerima'), 'supervisor_id' => __('Atasan penerima')] as $field => $label)
                        <div class="scm-field">
                            <label for="receipt-{{ $key }}-{{ $field }}">{{ $label }}</label>
                            <select id="receipt-{{ $key }}-{{ $field }}" wire:model="rows.{{ $key }}.{{ $field }}">
                                <option value="">{{ __('Belum dipilih') }}</option>
                                @if(!empty($rows[$key][$field]) && !$people->has($rows[$key][$field]))
                                    <option value="{{ $rows[$key][$field] }}" disabled>{{ __('Akun tidak tersedia') }} #{{ $rows[$key][$field] }}</option>
                                @endif
                                @foreach($people as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <label class="scm-check"><input type="checkbox" wire:model="rows.{{ $key }}.is_active"> {{ __('Active') }}</label>
                    <div class="scm-actions">
                        <x-filament::button type="submit" aria-label="{{ __('Save') }} {{ $scope }}">{{ __('Save') }}</x-filament::button>
                    </div>
                </div>
                @if(!$versions[$key])
                    <p class="scm-help">{{ __('Belum diatur. Penerimaan masih mengikuti izin departemen.') }}</p>
                @endif
                @error('rows.'.$key)<p class="scm-error" role="alert">{{ $message }}</p>@enderror
            </fieldset>
        </form>
    @endforeach
</section>
