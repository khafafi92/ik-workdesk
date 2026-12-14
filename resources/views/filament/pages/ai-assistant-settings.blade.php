<x-filament-panels::page>
    <div class="ik-ai-settings">
        <section class="ik-ai-settings-panel" aria-labelledby="ai-provider-title">
            <header>
                <h2 id="ai-provider-title">Penyedia AI</h2>
                <p>Atur model, API key, dan batas pemakaian setiap penyedia untuk Tanya Aku.</p>
            </header>

            <div class="ik-ai-field ik-ai-provider-picker">
                <label for="ai-provider">Penyedia AI</label>
                <select id="ai-provider" wire:model.live="provider" wire:loading.attr="disabled" wire:target="provider,save" aria-describedby="ai-provider-help">
                    @foreach ($providers as $providerId => $label)
                        <option value="{{ $providerId }}">{{ $label }}</option>
                    @endforeach
                </select>
                <p class="ik-ai-help" id="ai-provider-help">Simpan perubahan sebelum memilih penyedia lain. Setiap penyedia memiliki pengaturan sendiri.</p>
                @error('provider')
                    <p class="ik-ai-error" role="alert">{{ $message }}</p>
                @enderror
                <p class="ik-ai-loading" role="status" wire:loading wire:target="provider">Memuat pengaturan penyedia...</p>
            </div>

            <form wire:submit="save" wire:key="ai-settings-{{ $provider }}">
                <fieldset class="ik-ai-settings-form" wire:loading.attr="disabled" wire:target="provider,save">
                    <legend class="ik-ai-provider-legend">Pengaturan {{ $providerLabel }}</legend>
                    @if ($provider === 'sumopod')
                        <div class="ik-ai-field">
                            <label for="ai-base-url">Base URL API</label>
                            <input id="ai-base-url" type="url" wire:model="baseUrl" maxlength="500" required placeholder="https://ai.sumopod.com/v1" aria-describedby="ai-base-url-help">
                            <p class="ik-ai-help" id="ai-base-url-help">Masukkan Base URL dari penyedia API yang kompatibel dengan OpenAI, tanpa /chat/completions.</p>
                            @error('baseUrl')
                                <p class="ik-ai-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                    <div class="ik-ai-field">
                        <label for="ai-model">ID model utama {{ $providerLabel }}</label>
                        <input
                            id="ai-model"
                            type="text"
                            wire:model="model"
                            maxlength="100"
                            autocomplete="off"
                            required
                            aria-describedby="ai-model-help"
                        >
                        @error('model')
                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                        @enderror
                        <p class="ik-ai-help" id="ai-model-help">Masukkan ID model yang tersedia pada akun {{ $providerLabel }} Anda.</p>
                    </div>

                    <div class="ik-ai-field">
                        <label for="ai-additional-models">ID model tambahan</label>
                        <textarea
                            id="ai-additional-models"
                            wire:model="additionalModels"
                            rows="3"
                            maxlength="10000"
                            spellcheck="false"
                            aria-describedby="ai-additional-models-help @error('additionalModels') ai-additional-models-error @enderror"
                            @error('additionalModels') aria-invalid="true" @enderror
                        ></textarea>
                        <p class="ik-ai-help" id="ai-additional-models-help">Isi satu ID per baris. Saat {{ $providerLabel }} aktif, semua model yang disimpan muncul di menu Pilih AI dan berbagi API key serta batas token penyedia.</p>
                        @error('additionalModels')
                            <p class="ik-ai-error" id="ai-additional-models-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="ik-ai-field">
                        <label for="ai-api-key">API key {{ $providerLabel }}</label>
                        <input
                            id="ai-api-key"
                            type="password"
                            wire:model="apiKey"
                            autocomplete="new-password"
                            maxlength="500"
                            placeholder="{{ $apiKeyConfigured ? __('Fill it up just to change key.') : __('Insert API key') }}"
                        >
                        @error('apiKey')
                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                        @enderror
                        <p class="ik-ai-help">
                            Status key: {{ $apiKeyConfigured ? __('Saved') : __('Not set') }}.
                            {{ __('WorkDesk keeps keys encrypted and does not re-show them.') }}
                        </p>
                    </div>

                    <div class="ik-ai-field">
                        <label for="ai-monthly-token-limit">Batas token internal per bulan</label>
                        <input
                            id="ai-monthly-token-limit"
                            type="number"
                            wire:model="monthlyTokenLimit"
                            min="1"
                            max="1000000000"
                            step="1"
                            inputmode="numeric"
                            required
                        >
                        @error('monthlyTokenLimit')
                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                        @enderror
                        <p class="ik-ai-help">
                            {{ __('This limit applies to') }} {{ $providerLabel }} {{ __('it\'s not a balance or an official quota provider.') }}
                        </p>
                    </div>

                    <label class="ik-ai-toggle">
                        <input type="checkbox" wire:model="isEnabled">
                        <span>Aktifkan {{ $providerLabel }} untuk pengguna</span>
                    </label>
                    @error('isEnabled')
                        <p class="ik-ai-error" role="alert">{{ $message }}</p>
                    @enderror

                    <label class="ik-ai-toggle">
                        <input type="checkbox" wire:model="isDefault">
                        <span>Gunakan model utama ini saat membuka Tanya Aku</span>
                    </label>
                    <p class="ik-ai-help">Model default harus aktif. Jika dinonaktifkan, WorkDesk memilih penyedia aktif berikutnya.</p>
                    @error('isDefault')
                        <p class="ik-ai-error" role="alert">{{ $message }}</p>
                    @enderror

                    <div class="ik-ai-master-source">
                        <label class="ik-ai-toggle">
                            <input type="checkbox" wire:model="allowsPersonalSources" aria-describedby="ai-master-source-help">
                            <span>Izinkan Sumber Saya untuk {{ $providerLabel }}</span>
                        </label>
                        <p class="ik-ai-help" id="ai-master-source-help">Saat pengguna memilih sumber pribadi, WorkDesk mengirim potongan teks yang relevan ke penyedia ini untuk menyusun jawaban.</p>
                        @error('allowsPersonalSources')
                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <button class="ik-ai-primary-button" type="submit" wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">Simpan pengaturan</span>
                        <span wire:loading wire:target="save">Menyimpan...</span>
                    </button>
                </fieldset>
            </form>
        </section>

        <section class="ik-ai-settings-panel" aria-labelledby="ai-master-sources-title">
            <header>
                <h2 id="ai-master-sources-title">Sumber pribadi</h2>
                <p>WorkDesk menyimpan {{ number_format($personalSourceCount) }} sumber pribadi. Setiap pengguna mengelola dokumen dan referensi miliknya di Sumber Saya.</p>
            </header>
            <a class="ik-ai-source-link" href="{{ \App\Filament\Pages\AiAssistantSourcesPage::getUrl() }}" wire:navigate>Buka Sumber Saya</a>
        </section>

        <section class="ik-ai-settings-panel" aria-labelledby="ai-usage-title">
            <header>
                <h2 id="ai-usage-title">Pemakaian token</h2>
                <p>Ringkasan {{ $providerLabel }} dari seluruh pengguna untuk {{ $periodLabel }}.</p>
            </header>

            @if ($limit > 0)
                <div class="ik-ai-usage-summary">
                    <p>{{ number_format($usedTokens) }} terpakai dari {{ number_format($limit) }} token</p>
                    <p>Sisa internal: {{ number_format($remainingTokens) }} token ({{ $remainingPercent }}%)</p>
                    <div
                        class="ik-ai-progress-track"
                        role="progressbar"
                        aria-label="{{ __('The remaining internal token limit') }}"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="{{ $remainingPercent }}"
                    >
                        <span style="width: {{ $remainingPercent }}%"></span>
                    </div>
                    <p class="ik-ai-help">
                        {{ __('Usage recorded from input tokens and reported responses') }} {{ $providerLabel }}{{ __('WorkDesk doesn\'t read the provider account balance.') }}
                    </p>
                </div>
            @else
                <p class="ik-ai-empty" role="status">
                    {{ __('The token limit is not set. Set the month limit above to start monitoring the use.') }}
                </p>
            @endif

            @if ($userUsage->isNotEmpty())
                <div class="ik-ai-user-usage">
                    <h3>Pemakaian per pengguna ({{ $periodLabel }})</h3>
                    <ul>
                        @foreach ($userUsage as $usageRow)
                            <li>
                                <span>{{ $usageRow->user?->name ?? 'Pengguna #'.$usageRow->user_id }}</span>
                                <span>{{ number_format((int) $usageRow->total_tokens) }} token ({{ (int) $usageRow->reply_count }} balasan)</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
