<x-filament-panels::page>
    <div class="ik-ai-settings ik-ai-sources">
        <div class="ik-ai-disclosure ik-ai-disclosure-panel">
            <p>Dokumen dan referensi di sini hanya bisa diakses dari akun Anda. Saat Anda memilih sumber pribadi di Tanya Aku, WorkDesk mengirim potongan yang relevan ke penyedia AI terpilih.</p>
            <a class="ik-ai-source-link" href="{{ \App\Filament\Pages\AiAssistantChat::getUrl() }}" wire:navigate>Kembali ke Tanya Aku</a>
        </div>

        <section class="ik-ai-settings-panel" aria-labelledby="ai-source-add">
            <header>
                <h2 id="ai-source-add">Tambah sumber</h2>
                <p>Unggah dokumen atau tempel teks yang ingin dijadikan rujukan.</p>
            </header>

            <form
                wire:submit="saveSource"
                x-data="{ uploading: false, uploadError: '' }"
                x-on:submit.capture="if (uploading) { $event.preventDefault(); $event.stopImmediatePropagation(); }"
            >
                <fieldset class="ik-ai-settings-form" wire:loading.attr="disabled" wire:target="sourceType,saveSource">
                    <div class="ik-ai-field">
                        <label for="ai-source-type">Jenis sumber</label>
                        <select id="ai-source-type" wire:model.live="sourceType" x-bind:disabled="uploading" x-on:change="uploadError = ''">
                            <option value="file">Dokumen</option>
                            <option value="text">Teks referensi</option>
                        </select>
                        @error('sourceType')
                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="ik-ai-field">
                        <label for="ai-source-title">Judul{{ $sourceType === 'file' ? ' (opsional)' : '' }}</label>
                        <input id="ai-source-title" type="text" maxlength="160" wire:model="sourceTitle" @required($sourceType === 'text')>
                        @error('sourceTitle')
                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    @if ($sourceType === 'file')
                        <div class="ik-ai-field" wire:key="ai-source-file">
                            <label for="ai-source-document">File dokumen</label>
                            <input
                                id="ai-source-document"
                                type="file"
                                wire:model="document"
                                accept=".pdf,.docx,.txt,.md,.csv"
                                aria-describedby="ai-source-document-help"
                                x-on:change.capture="
                                    uploadError = '';
                                    if ($el.files[0]?.size > 10 * 1024 * 1024) {
                                        $event.stopImmediatePropagation();
                                        $el.value = '';
                                        uploadError = 'Ukuran dokumen maksimal 10 MB.';
                                    }
                                "
                                x-on:livewire-upload-start="uploading = true"
                                x-on:livewire-upload-finish="uploading = false; $el.value = ''"
                                x-on:livewire-upload-cancel="uploading = false"
                                x-on:livewire-upload-error="uploading = false; uploadError = 'Gagal mengunggah file. Coba unggah kembali.'; $el.value = ''"
                            >
                            <p class="ik-ai-help" id="ai-source-document-help">{{ config('services.tanya_aku_ocr.enabled') ? 'PDF termasuk hasil pindai, DOCX, TXT, MD, atau CSV.' : 'PDF dengan teks yang bisa disalin, DOCX, TXT, MD, atau CSV.' }} Maksimal 10 MB.</p>
                            @if ($document instanceof \Illuminate\Http\UploadedFile)
                                <p class="ik-ai-help">Siap disimpan: {{ $document->getClientOriginalName() }}</p>
                            @endif
                            @error('document')
                                <p class="ik-ai-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    @else
                        <div class="ik-ai-field" wire:key="ai-source-text">
                            <label for="ai-source-text">Teks referensi</label>
                            <textarea id="ai-source-text" rows="6" maxlength="{{ \App\Services\AiAttachmentProcessor::MAX_TEXT_CHARS }}" wire:model="referenceText" aria-describedby="ai-source-text-help" required></textarea>
                            <p class="ik-ai-help" id="ai-source-text-help">Maksimal 45.000 karakter. Untuk teks yang lebih panjang, unggah file TXT.</p>
                            @error('referenceText')
                                <p class="ik-ai-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                    <p class="ik-ai-error" role="alert" x-show="uploadError" x-text="uploadError" x-cloak></p>
                    <p class="ik-ai-loading" role="status" x-show="uploading" x-cloak>Mengunggah dokumen…</p>
                    <button type="submit" class="ik-ai-primary-button" x-bind:disabled="uploading">
                        <span wire:loading.remove wire:target="saveSource">Simpan sumber</span>
                        <span wire:loading wire:target="saveSource">Menyimpan sumber…</span>
                    </button>
                </fieldset>
            </form>
        </section>

        <section class="ik-ai-settings-panel" aria-labelledby="ai-saved-sources">
            <header>
                <h2 id="ai-saved-sources">Sumber tersimpan</h2>
            </header>
            @if ($sources->isEmpty())
                <p class="ik-ai-help" role="status">Belum ada sumber. Unggah dokumen atau tambahkan teks referensi di atas.</p>
            @else
                <ul class="ik-ai-source-list" @if ($sources->getCollection()->contains('ocr_status', 'pending')) wire:poll.5s @endif>
                    @foreach ($sources as $source)
                        <li wire:key="ai-source-{{ $source->id }}">
                            <div>
                                <strong>{{ $source->title }}</strong>
                                <p class="ik-ai-help">{{ $source->file_name ?? 'Teks referensi' }}</p>
                                <p class="ik-ai-help" role="status">{{ match ($source->ocr_status) {
                                    'pending' => 'Menunggu hasil pembacaan PDF.',
                                    'failed' => 'PDF gagal dibaca. Periksa apakah halaman jelas dan file dapat dibuka tanpa kata sandi.',
                                    default => 'Siap digunakan.',
                                } }}</p>
                            </div>
                            <div class="ik-ai-source-actions">
                                @if ($source->ocr_status === 'failed' && config('services.tanya_aku_ocr.enabled'))
                                    <button type="button" class="ik-ai-msg-copy" wire:click="retryOcr({{ $source->id }})" wire:loading.attr="disabled" aria-label="Baca ulang {{ $source->title }}">Baca ulang</button>
                                @endif
                                <a class="ik-ai-source-link" href="{{ route('ai-assistant.source.download', $source->id) }}" aria-label="Unduh {{ $source->title }}">Unduh</a>
                                <button
                                    type="button"
                                    class="ik-ai-msg-copy"
                                    wire:click="deleteSource({{ $source->id }})"
                                    wire:confirm="Hapus sumber ini dari Sumber Saya? Kutipan yang sudah tersimpan tetap dapat dibaca di riwayat percakapan."
                                    wire:loading.attr="disabled"
                                    wire:target="deleteSource"
                                    aria-label="Hapus {{ $source->title }}"
                                >Hapus</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($sources->hasPages())
                    <x-filament::pagination :paginator="$sources" />
                @endif
            @endif
        </section>
    </div>
</x-filament-panels::page>
