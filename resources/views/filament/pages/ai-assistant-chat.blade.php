<x-filament-panels::page>
    <section
        class="ik-ai-chat"
        aria-label="{{ __('Ask Me conversation') }}"
        x-data="{
            scrollBottom() {
                this.$nextTick(() => {
                    const box = this.$refs.messagesBox;
                    if (box) box.scrollTop = box.scrollHeight;
                });
            },
            linkCitations(markdown, messageId, labels) {
                if (!labels.length) return;
                const walker = document.createTreeWalker(markdown, NodeFilter.SHOW_TEXT);
                const nodes = [];
                while (walker.nextNode()) {
                    const node = walker.currentNode;
                    if (!node.parentElement.closest('a, pre, code') && node.textContent.includes('[S')) nodes.push(node);
                }
                for (const node of nodes) {
                    const text = node.textContent;
                    const fragment = document.createDocumentFragment();
                    let end = 0;
                    for (const match of text.matchAll(/\[(S\d+)\]/g)) {
                        if (!labels.includes(match[1])) continue;
                        const id = 'ai-citation-' + messageId + '-' + match[1];
                        const link = document.createElement('a');
                        link.href = '#' + id;
                        link.className = 'ik-ai-citation';
                        link.textContent = match[0];
                        link.setAttribute('aria-label', 'Baca kutipan ' + match[1]);
                        link.addEventListener('click', (event) => {
                            const details = document.getElementById(id);
                            if (!details) return;
                            event.preventDefault();
                            details.open = true;
                            details.querySelector('summary').focus();
                            details.scrollIntoView({ block: 'nearest' });
                        });
                        fragment.append(text.slice(end, match.index), link);
                        end = match.index + match[0].length;
                    }
                    if (end) {
                        fragment.append(text.slice(end));
                        node.replaceWith(fragment);
                    }
                }
            },
            enhanceCodeBlocks() {
                const box = this.$refs.messagesBox;
                if (!box) return;
                box.querySelectorAll('pre').forEach((pre) => {
                    if (pre.dataset.copyReady === '1') return;
                    pre.dataset.copyReady = '1';
                    const codeEl = pre.querySelector('code');
                    const rawCode = codeEl?.innerText ?? pre.innerText;
                    const cls = codeEl?.className ?? '';
                    const trimmed = rawCode.trim();
                    const isSvg = cls.includes('language-svg') || trimmed.startsWith('<svg');
                    const isHtml = cls.includes('language-html') || trimmed.startsWith('<!DOCTYPE') || trimmed.startsWith('<html') || trimmed.startsWith('<style');

                    const bar = document.createElement('div');
                    bar.className = 'ik-ai-code-actions';

                    if (isSvg || isHtml) {
                        const previewBtn = document.createElement('button');
                        previewBtn.type = 'button';
                        previewBtn.className = 'ik-ai-code-copy';
                        previewBtn.textContent = 'Pratinjau Visual';
                        let frame = null;
                        previewBtn.addEventListener('click', () => {
                            if (frame) {
                                frame.remove();
                                frame = null;
                                previewBtn.textContent = 'Pratinjau Visual';
                                return;
                            }
                            frame = document.createElement('iframe');
                            frame.className = 'ik-ai-preview-frame';
                            frame.setAttribute('sandbox', '');
                            frame.setAttribute('title', 'Pratinjau desain');
                            const policy = document.createElement('meta');
                            policy.httpEquiv = 'Content-Security-Policy';
                            policy.content = `default-src 'none'; style-src 'unsafe-inline'; img-src data:; form-action 'none'`;
                            const head = '<!doctype html>' + policy.outerHTML;
                            frame.srcdoc = isSvg
                                ? head + '<body style=\'margin:0;display:flex;align-items:center;justify-content:center;min-height:100vh;background:#ffffff;\'>' + rawCode
                                : head + rawCode;
                            pre.insertAdjacentElement('afterend', frame);
                            previewBtn.textContent = 'Tutup Pratinjau';
                        });
                        bar.appendChild(previewBtn);

                        const dlBtn = document.createElement('button');
                        dlBtn.type = 'button';
                        dlBtn.className = 'ik-ai-code-copy';
                        dlBtn.textContent = isSvg ? 'Unduh .svg' : 'Unduh .html';
                        dlBtn.addEventListener('click', () => {
                            const blob = new Blob([rawCode], { type: isSvg ? 'image/svg+xml' : 'text/html' });
                            const url = URL.createObjectURL(blob);
                            const a = document.createElement('a');
                            a.href = url;
                            a.download = isSvg ? 'desain.svg' : 'desain.html';
                            a.click();
                            URL.revokeObjectURL(url);
                        });
                        bar.appendChild(dlBtn);
                    }

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'ik-ai-code-copy';
                    btn.textContent = 'Salin kode';
                    btn.addEventListener('click', () => this.copyText(rawCode, btn, 'Salin kode'));
                    bar.appendChild(btn);
                    pre.insertAdjacentElement('beforebegin', bar);
                });
            },
            uploadDroppedOrPasted(files) {
                if (!files || !files.length || this.uploading) return;
                const input = this.$refs.fileInput;
                if (!input || input.disabled) return;
                const dt = new DataTransfer();
                Array.from(files).forEach((file) => dt.items.add(file));
                input.files = dt.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            },
            handlePaste(event) {
                const directFiles = Array.from(event.clipboardData?.files || []);
                const itemFiles = Array.from(event.clipboardData?.items || [])
                    .filter((item) => item.kind === 'file')
                    .map((item) => item.getAsFile())
                    .filter(Boolean);
                const files = directFiles.length > 0 ? directFiles : itemFiles;
                if (files.length > 0) {
                    event.preventDefault();
                    this.uploadDroppedOrPasted(files);
                }
            },
            handleDrop(event) {
                this.isDragging = false;
                const files = event.dataTransfer?.files;
                if (files && files.length > 0) {
                    this.uploadDroppedOrPasted(files);
                }
            },
            isDragging: false,
            uploading: false,
            switchingThread: false,
            uploadError: '',
            sending: false,
            historyOpen: window.matchMedia('(min-width: 821px)').matches,
            toolbarOpen: false,
            async sendQuestion() {
                const input = this.$refs.questionInput;
                if (this.sending || this.switchingThread || this.uploading || this.$refs.submitButton.disabled) return;
                const draft = input.value;
                this.$wire.set('question', draft, false);
                this.pendingPrompt = draft.trim();
                this.pendingHasFiles = !!this.$el.querySelector('.ik-ai-pending-chip');
                this.sending = true;
                input.value = '';
                this.autoResize(input);
                this.scrollBottom();
                try {
                    await this.$wire.send();
                } finally {
                    this.sending = false;
                    this.pendingPrompt = '';
                    this.pendingHasFiles = false;
                    input.value = this.$wire.question ?? draft;
                    this.$nextTick(() => this.autoResize(input));
                }
            },
            pendingPrompt: '',
            pendingHasFiles: false,
            async switchThread(action) {
                if (this.switchingThread) return;
                this.switchingThread = true;
                try {
                    await action();
                    if (window.matchMedia('(max-width: 820px)').matches) this.historyOpen = false;
                } finally {
                    this.switchingThread = false;
                }
            },
            async copyText(text, button, label) {
                try {
                    await navigator.clipboard.writeText(text);
                    button.textContent = 'Tersalin';
                } catch {
                    button.textContent = 'Gagal menyalin';
                }
                clearTimeout(button.resetCopyLabel);
                button.resetCopyLabel = setTimeout(() => { button.textContent = label; }, 1800);
            },
            useStarter(text) {
                $wire.set('question', text);
                this.$nextTick(() => {
                    const el = this.$refs.questionInput;
                    if (el) {
                        el.focus();
                        el.style.height = 'auto';
                        el.style.height = Math.min(el.scrollHeight, 220) + 'px';
                    }
                });
            },
            autoResize(el) {
                el.style.height = 'auto';
                el.style.height = Math.min(el.scrollHeight, 220) + 'px';
            },
        }"
        x-init="scrollBottom(); enhanceCodeBlocks()"
        x-on:ik-ai-scroll-bottom.window="pendingPrompt = ''; pendingHasFiles = false; uploadError = ''; scrollBottom(); $nextTick(() => { enhanceCodeBlocks(); if ($refs.questionInput) { $refs.questionInput.style.height = 'auto'; } })"
        x-on:ik-ai-focus-question.window="$nextTick(() => { $refs.questionInput?.focus(); if ($refs.questionInput) autoResize($refs.questionInput); })"
    >
        @if (! $assistantAvailable)
            <a class="ik-ai-source-link" href="{{ \App\Filament\Pages\AiAssistantSourcesPage::getUrl() }}" wire:navigate>Sumber Saya</a>
            <div class="ik-ai-empty" role="status">
                <p>Tanya Aku belum tersedia. Minta administrator menyiapkan penyedia AI dan batas token.</p>
                @if (auth()->user()?->is_admin === true || auth()->user()?->hasRole('system-admin') === true)
                    <a href="{{ \App\Filament\Pages\AiAssistantSettingsPage::getUrl() }}">Buka Master Tanya Aku</a>
                @endif
            </div>
        @else
            <div class="ik-ai-chat-nav">
                <button type="button" class="ik-ai-nav-action" x-on:click="historyOpen = !historyOpen" x-bind:aria-expanded="historyOpen" aria-controls="ai-history">Riwayat</button>
                <details class="ik-ai-model-settings" wire:ignore.self x-on:click.outside="$el.open = false" x-on:keydown.escape.prevent="$el.open = false; $el.querySelector('summary').focus()">
                    <summary class="ik-ai-nav-action">{{ $selectedModelLabel ? 'Pilih AI: '.$selectedModelLabel : 'Pilih AI' }}</summary>
                    <div class="ik-ai-field ik-ai-chat-model-picker">
                        <label for="ai-chat-provider">Model AI</label>
                        <select id="ai-chat-provider" wire:model.live="modelSelection" wire:loading.attr="disabled" wire:target="send,regenerate" aria-describedby="ai-chat-provider-help">
                            <option value="" disabled>Pilih model</option>
                            @foreach ($availableModels as $selection => $label)
                                <option value="{{ $selection }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="ik-ai-help" id="ai-chat-provider-help">Model dari penyedia yang sama berbagi riwayat dan kuota token.</p>
                        @if ($tokenLimit > 0)
                            <div class="ik-ai-quota-bar" aria-label="Kuota token bulanan">
                                <div class="ik-ai-quota-meta">
                                    <span>Sisa kuota bulan ini ({{ $providerLabel }}): <strong>{{ number_format($remainingTokens) }}</strong> / {{ number_format($tokenLimit) }} token</span>
                                    <span>{{ $usagePercent }}% terpakai</span>
                                </div>
                                <div class="ik-ai-progress-track">
                                    <span
                                        class="{{ $usagePercent >= 95 ? 'is-danger' : ($usagePercent >= 80 ? 'is-warn' : '') }}"
                                        style="width: {{ $usagePercent }}%"
                                    ></span>
                                </div>
                            </div>
                        @endif
                        <p class="ik-ai-help">Penyedia AI menerima pertanyaan, lampiran, dan kutipan yang Anda gunakan.</p>
                    </div>
                </details>
                <a class="ik-ai-source-link" href="{{ \App\Filament\Pages\AiAssistantSourcesPage::getUrl() }}" wire:navigate>Sumber Saya</a>
            </div>
            @if (! $selectedModelAvailable || $errors->hasAny(['provider', 'modelSelection']))
                <p class="ik-ai-error" role="alert">Model belum tersedia. Pilih model yang aktif atau hubungi administrator.</p>
            @endif
            @if ($selectedModelAvailable && $remainingTokens === 0)
                <p class="ik-ai-error" role="status">Kuota token bulan ini sudah habis. Pilih penyedia lain atau hubungi administrator.</p>
            @endif
            <p class="ik-ai-loading" role="status" wire:loading wire:target="modelSelection">Memuat pilihan model…</p>
            <p class="ik-ai-loading" role="status" wire:loading wire:target="newThread,selectThread,deleteThread">Memuat riwayat percakapan…</p>

            <div class="ik-ai-workspace" x-bind:class="{ 'is-history-hidden': !historyOpen }">
                <aside class="ik-ai-threads" id="ai-history" x-show="historyOpen" x-cloak aria-label="Daftar percakapan">
                    <button type="button" class="ik-ai-new-thread-btn" x-on:click="switchThread(() => $wire.newThread())" wire:loading.attr="disabled">
                        Percakapan baru
                    </button>
                    <input
                        type="search"
                        class="ik-ai-thread-search"
                        wire:model.live.debounce.300ms="threadSearch"
                        placeholder="Cari percakapan..."
                        aria-label="Cari percakapan"
                    >
                    <ul class="ik-ai-thread-list">
                        @forelse ($threads as $thread)
                            <li
                                class="ik-ai-thread-item {{ $threadId === $thread->id ? 'is-active' : '' }}"
                                wire:key="ai-thread-{{ $thread->id }}"
                            >
                                @if ($editingThreadId === $thread->id)
                                    <form wire:submit="saveThreadTitle" class="ik-ai-thread-rename-form" x-on:keydown.escape.prevent="$wire.cancelRenameThread()">
                                        <input
                                            type="text"
                                            x-init="$nextTick(() => $el.focus())"
                                            wire:model="editingThreadTitle"
                                            maxlength="160"
                                            aria-label="Judul percakapan"
                                            required
                                        >
                                        @error('editingThreadTitle')
                                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                                        @enderror
                                        <div class="ik-ai-thread-rename-actions">
                                            <button type="submit">Simpan</button>
                                            <button type="button" wire:click="cancelRenameThread">Batal</button>
                                        </div>
                                    </form>
                                @else
                                    <button
                                        type="button"
                                        class="ik-ai-thread-select"
                                        x-on:click="switchThread(() => $wire.selectThread({{ $thread->id }}))"
                                        @if ($threadId === $thread->id) aria-current="true" @endif
                                    >
                                        <span>@if($thread->is_pinned)<em class="ik-ai-pin-tag">Disematkan</em> @endif{{ $thread->title }}</span>
                                        <small>{{ $thread->updated_at?->diffForHumans() }}</small>
                                    </button>
                                    <button
                                        type="button"
                                        class="ik-ai-thread-action {{ $thread->is_pinned ? 'is-pinned' : '' }}"
                                        wire:click="togglePinThread({{ $thread->id }})"
                                        aria-label="{{ $thread->is_pinned ? 'Lepas sematan' : 'Sematkan percakapan' }}"
                                        title="{{ $thread->is_pinned ? 'Lepas sematan' : 'Sematkan' }}"
                                    >
                                        &#9733;
                                    </button>
                                    <button
                                        type="button"
                                        class="ik-ai-thread-action"
                                        wire:click="startRenameThread({{ $thread->id }})"
                                        aria-label="Ubah judul percakapan"
                                        title="Ubah judul"
                                    >
                                        &#9998;
                                    </button>
                                    <button
                                        type="button"
                                        class="ik-ai-thread-delete"
                                        wire:click="deleteThread({{ $thread->id }})"
                                        wire:confirm="Hapus percakapan ini?"
                                        aria-label="Hapus percakapan"
                                        title="Hapus"
                                    >
                                        &times;
                                    </button>
                                @endif
                            </li>
                        @empty
                            <li class="ik-ai-thread-empty">
                                {{ trim($threadSearch) !== '' ? 'Judul percakapan tidak ditemukan.' : 'Belum ada percakapan tersimpan.' }}
                            </li>
                        @endforelse
                    </ul>
                </aside>

                <div class="ik-ai-conversation">
                    <button type="button" class="ik-ai-toolbar-toggle" aria-controls="ai-chat-tools" x-bind:aria-expanded="toolbarOpen" x-on:click="toolbarOpen = !toolbarOpen">
                        Pengaturan percakapan
                        <x-filament::icon icon="heroicon-o-chevron-down" aria-hidden="true" />
                    </button>
                    <div class="ik-ai-conv-toolbar" id="ai-chat-tools" x-bind:class="{ 'is-open': toolbarOpen }">
                        <div class="ik-ai-mode-picker">
                            <label for="ai-response-mode">Gaya jawaban</label>
                            <select id="ai-response-mode" wire:model="responseMode" wire:loading.attr="disabled" wire:target="send,regenerate" x-on:change="if ($el.value === 'image') $wire.set('answerSource', 'model', false)">
                                <option value="default">Normal</option>
                                <option value="concise">Ringkas</option>
                                <option value="analysis">Analisis mendalam</option>
                                <option value="code">Bantuan kode</option>
                                @if (in_array($provider, ['openai', 'gemini'], true))
                                    <option value="image">Buat gambar</option>
                                @endif
                            </select>
                            <button
                                type="button"
                                class="ik-ai-msg-copy {{ trim($threadInstruction) !== '' ? 'is-active' : '' }}"
                                wire:click="$toggle('showInstructionPanel')"
                                aria-expanded="{{ $showInstructionPanel ? 'true' : 'false' }}"
                            >
                                Instruksi khusus{{ trim($threadInstruction) !== '' ? ' (Aktif)' : '' }}
                            </button>
                        </div>
                        <div class="ik-ai-msg-actions">
                            @if ($threadTokens > 0)
                                <span class="ik-ai-message-tokens">Thread: {{ number_format($threadTokens) }} token</span>
                            @endif
                            @if ($threadId !== null && $messages->isNotEmpty())
                                <button type="button" class="ik-ai-msg-copy" wire:click="exportThread">
                                    Ekspor (.md)
                                </button>
                            @endif
                        </div>
                    </div>
                    @if ($showInstructionPanel)
                        <form wire:submit="saveThreadInstruction" class="ik-ai-instruction-panel" x-on:keydown.escape.prevent="$wire.set('showInstructionPanel', false)">
                            <label for="ai-thread-instruction">Instruksi khusus untuk percakapan ini (opsional)</label>
                            <textarea
                                id="ai-thread-instruction"
                                wire:model="threadInstruction"
                                x-init="$nextTick(() => $el.focus())"
                                rows="2"
                                maxlength="1000"
                                placeholder="Contoh: Jawab dalam Bahasa Inggris formal, atau fokus pada standar ISO 9001 & K3LL."
                            ></textarea>
                            @error('threadInstruction')
                                <p class="ik-ai-error" role="alert">{{ $message }}</p>
                            @enderror
                            <div class="ik-ai-thread-rename-actions">
                                <button type="submit">Simpan instruksi</button>
                                <button type="button" wire:click="$set('showInstructionPanel', false)">Tutup</button>
                            </div>
                        </form>
                    @endif
                    <div
                        class="ik-ai-messages"
                        x-ref="messagesBox"
                        role="log"
                        aria-label="{{ __('Personal chat history') }}"
                        aria-live="polite"
                        aria-relevant="additions"
                        tabindex="0"
                    >
                        @forelse ($messages as $chatMessage)
                            <article
                                class="ik-ai-message {{ $chatMessage->role === 'user' ? 'is-user' : 'is-assistant' }}"
                                wire:key="ai-message-{{ $chatMessage->id }}"
                            >
                                <div class="ik-ai-message-head">
                                    <div>
                                        <strong>{{ $chatMessage->role === 'user' ? 'Anda' : 'Tanya Aku' }}</strong>
                                        @if ($chatMessage->role === 'assistant' && $chatMessage->model)
                                            <span class="ik-ai-message-model">{{ $chatMessage->model }}</span>
                                        @endif
                                        @if ($chatMessage->role === 'assistant' && (($chatMessage->prompt_tokens ?? 0) + ($chatMessage->completion_tokens ?? 0)) > 0)
                                            <span class="ik-ai-message-tokens">{{ number_format(($chatMessage->prompt_tokens ?? 0) + ($chatMessage->completion_tokens ?? 0)) }} token</span>
                                        @endif
                                    </div>
                                    @if ($chatMessage->role === 'assistant')
                                        <div class="ik-ai-msg-actions">
                                            @if ($loop->last && $threadId !== null && $selectedModelAvailable && $remainingTokens > 0 && (! $chatMessage->uses_personal_sources || $personalSourcesAllowed))
                                                <button
                                                    type="button"
                                                    class="ik-ai-msg-copy"
                                                    wire:click="regenerate"
                                                    wire:loading.attr="disabled"
                                                    wire:target="send,regenerate"
                                                >
                                                    {{ $chatMessage->uses_personal_sources ? 'Jawab ulang dengan sumber' : 'Jawab ulang' }}
                                                </button>
                                            @endif
                                            <button
                                                type="button"
                                                class="ik-ai-msg-copy"
                                                aria-live="polite"
                                                x-on:click="copyText(@js($chatMessage->content), $el, 'Salin')"
                                            >Salin</button>
                                        </div>
                                    @elseif ($loop->remaining <= 1 && $threadId !== null)
                                        <button
                                            type="button"
                                            class="ik-ai-msg-copy"
                                            wire:click="editLastQuestion"
                                        >
                                            Salin ke input
                                        </button>
                                    @endif
                                </div>

                                @if ($chatMessage->attachmentsList() !== [])
                                    <div class="ik-ai-message-attachments">
                                        @foreach ($chatMessage->attachmentsList() as $attachmentIndex => $attachment)
                                            @php
                                                $attachmentUrl = route('ai-assistant.attachment', ['message' => $chatMessage->id, 'index' => $attachmentIndex]);
                                            @endphp
                                            @if (\App\Models\AiAssistantMessage::isImageAttachment($attachment))
                                                <div class="ik-ai-image-wrap">
                                                    <a class="ik-ai-attachment-thumb" href="{{ $attachmentUrl }}?inline=1" target="_blank" rel="noopener">
                                                        <img src="{{ $attachmentUrl }}?inline=1" alt="{{ $attachment['name'] }}">
                                                    </a>
                                                    @if ($chatMessage->role === 'assistant')
                                                        <a class="ik-ai-image-download" href="{{ $attachmentUrl }}" download="{{ $attachment['name'] }}">
                                                            Unduh gambar ({{ $attachment['name'] }})
                                                        </a>
                                                    @endif
                                                </div>
                                            @else
                                                <a class="ik-ai-attachment-chip" href="{{ $attachmentUrl }}" target="_blank" rel="noopener">
                                                    <span>{{ $attachment['name'] }}</span>
                                                </a>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif

                                @if ($chatMessage->role === 'assistant')
                                    @php
                                        $sourceQuotes = $chatMessage->source_quotes ?? [];
                                    @endphp
                                    <div class="ik-ai-markdown" wire:ignore x-init="linkCitations($el, {{ $chatMessage->id }}, @js(array_keys($sourceQuotes)))">{!! $chatMessage->renderedMarkdown() !!}</div>
                                    @if ($chatMessage->source_references)
                                        <div class="ik-ai-message-sources">
                                            <p>Sumber yang dikirim</p>
                                            <ul>
                                                @foreach ($chatMessage->source_references as $label => $reference)
                                                    <li>
                                                        @if (isset($sourceQuotes[$label]))
                                                            <details id="ai-citation-{{ $chatMessage->id }}-{{ $label }}">
                                                                <summary>[{{ $label }}] {{ $reference['title'] }}{{ $existingReferences->has($reference['id']) ? '' : ' (dihapus)' }}@if ($reference['page'] ?? null) &middot; Halaman {{ $reference['page'] }}@endif</summary>
                                                                <blockquote>{{ $sourceQuotes[$label] }}</blockquote>
                                                                @if ($existingReferences->has($reference['id']))
                                                                    <a href="{{ route('ai-assistant.source.download', $reference['id']) }}" aria-label="Unduh {{ $reference['title'] }}">Unduh sumber</a>
                                                                @endif
                                                            </details>
                                                        @elseif ($existingReferences->has($reference['id']))
                                                            <a href="{{ route('ai-assistant.source.download', $reference['id']) }}" aria-label="Unduh {{ $reference['title'] }}">[{{ $label }}] {{ $reference['title'] }}</a>
                                                        @else
                                                            [{{ $label }}] {{ $reference['title'] }} (dihapus)
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif
                                @else
                                    <p>{{ $chatMessage->content }}</p>
                                @endif
                            </article>
                        @empty
                            <div class="ik-ai-empty-state" x-show="!sending">
                                <p class="ik-ai-empty">
                                    <span x-show="$wire.answerSource !== 'personal'">Apa yang ingin Anda tanyakan?</span>
                                    <span x-show="$wire.answerSource === 'personal'" x-cloak>Sebutkan topik atau judul sumber yang ingin Anda tanyakan.</span>
                                </p>
                                <fieldset class="ik-ai-starters" aria-label="Contoh pertanyaan cepat" x-show="$wire.answerSource !== 'personal'" x-bind:disabled="switchingThread" wire:loading.attr="disabled" wire:target="modelSelection,newThread,selectThread,deleteThread,send,regenerate">
                                    <button type="button" class="ik-ai-starter-chip" x-on:click="useStarter('Tolong ringkas poin-poin penting dari dokumen yang saya lampirkan.')">Ringkas dokumen PDF / Word</button>
                                    <button type="button" class="ik-ai-starter-chip" x-on:click="useStarter('Tolong analisa data pada file Excel/tabel berikut dan buat kesimpulannya.')">Analisa tabel / Excel</button>
                                    <button type="button" class="ik-ai-starter-chip" x-on:click="useStarter('Tolong periksa foto/screenshot ini dan jelaskan langkah perbaikannya.')">Analisa foto / screenshot</button>
                                    <button type="button" class="ik-ai-starter-chip" x-on:click="useStarter('Tolong bantu buatkan draf surat / SOP / kode untuk kebutuhan berikut: ')">Buat draf / bantu kode</button>
                                    <button type="button" class="ik-ai-starter-chip" x-on:click="useStarter('Buatkan desain animasi SVG / HTML CSS modern untuk banner keselamatan kerja K3.')">Buat desain SVG / animasi</button>
                                </fieldset>
                            </div>
                        @endforelse

                        <div x-show="sending" x-cloak class="ik-ai-optimistic-wrap">
                            <article class="ik-ai-message is-user" x-show="pendingPrompt !== '' || pendingHasFiles" x-cloak>
                                <div class="ik-ai-message-head">
                                    <strong>Anda</strong>
                                </div>
                                <p x-text="pendingPrompt !== '' ? pendingPrompt : 'Mengirim lampiran...'"></p>
                            </article>
                        </div>

                        <article class="ik-ai-message is-assistant ik-ai-thinking-bubble" wire:loading wire:target="send,regenerate">
                            <div class="ik-ai-message-head">
                                <strong>Tanya Aku</strong>
                                <span class="ik-ai-message-model">{{ $providerLabel }}</span>
                            </div>
                            <p class="ik-ai-thinking">
                                <span>Sedang berpikir</span>
                                <span class="ik-ai-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                            </p>
                        </article>
                    </div>

                    <form
                        x-on:submit.prevent="sendQuestion()"
                        class="ik-ai-composer"
                        x-bind:class="{ 'is-dragging': isDragging }"
                        x-on:dragover.prevent="isDragging = true"
                        x-on:dragleave.prevent="isDragging = false"
                        x-on:drop.prevent="handleDrop($event)"
                    >
                        <label class="ik-ai-visually-hidden" for="ai-question">Pertanyaan</label>
                        <textarea
                            id="ai-question"
                            x-ref="questionInput"
                            wire:model="question"
                            rows="1"
                            maxlength="4000"
                            placeholder="Tulis pesan&hellip;" aria-description="Tekan Enter untuk mengirim atau Shift+Enter untuk baris baru."
                            x-bind:readonly="switchingThread || sending"
                            wire:loading.attr="disabled"
                            wire:target="modelSelection,newThread,selectThread,deleteThread,send,regenerate,incomingAttachments"
                            x-on:input="autoResize($el)"
                            x-on:paste="handlePaste($event)"
                            x-on:keydown.enter="if (!$event.shiftKey && !$event.isComposing) { $event.preventDefault(); if (!$refs.submitButton.disabled) $el.closest('form').requestSubmit(); }"
                        ></textarea>

                        @if (! empty($attachments))
                            <div class="ik-ai-pending-attachments" aria-label="Lampiran siap dikirim">
                                @foreach ($attachments as $index => $pendingFile)
                                    @php
                                        $pendingName = $pendingFile instanceof \Illuminate\Http\UploadedFile ? $pendingFile->getClientOriginalName() : 'Lampiran';
                                        $pendingPreviewUrl = $pendingFile instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile
                                            && \App\Models\AiAssistantMessage::isImageAttachment(['mime' => $pendingFile->getMimeType()])
                                            && $pendingFile->isPreviewable() ? $pendingFile->temporaryUrl() : null;
                                    @endphp
                                    <span class="ik-ai-pending-chip" wire:key="pending-attachment-{{ $index }}">
                                        @if ($pendingPreviewUrl)
                                            <img class="ik-ai-pending-thumb" src="{{ $pendingPreviewUrl }}" alt="{{ $pendingName }}">
                                        @endif
                                        <span>{{ $pendingName }}</span>
                                        <button type="button" wire:click="removeAttachment({{ $index }})" aria-label="Hapus lampiran {{ $pendingName }}">&times;</button>
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        @error('question')
                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                        @enderror
                        @error('attachments')
                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                        @enderror
                        @error('attachments.*')
                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                        @enderror
                        <p class="ik-ai-error" role="alert" x-show="uploadError" x-text="uploadError" x-cloak></p>

                        <div class="ik-ai-composer-actions">
                            <div class="ik-ai-field ik-ai-answer-source" @if ($personalSourcesAllowed && $personalSourceCount === 0 && $hasPendingSources) wire:poll.5s @endif>
                                <label class="ik-ai-visually-hidden" for="ai-answer-source">Sumber jawaban</label>
                                <select
                                    id="ai-answer-source"
                                    wire:model="answerSource"
                                    wire:loading.attr="disabled"
                                    wire:target="modelSelection,newThread,selectThread,deleteThread,send,regenerate"
                                    x-bind:disabled="switchingThread || uploading"
                                    aria-describedby="ai-answer-source-help"
                                >
                                    <option value="model">Jawab dengan AI</option>
                                    <option value="personal" @disabled(! $personalSourcesAllowed || $personalSourceCount === 0) x-bind:disabled="$wire.responseMode === 'image' || @js(! $personalSourcesAllowed || $personalSourceCount === 0)">Gunakan sumber saya</option>
                                </select>
                            </div>
                            <div class="ik-ai-composer-tools" x-show="$wire.answerSource !== 'personal'">
                                <label class="ik-ai-attach-btn" for="ai-attachments" title="Lampirkan file (maksimal 5 file, 10 MB per file)">
                                    <input
                                        id="ai-attachments"
                                        x-ref="fileInput"
                                        type="file"
                                        wire:model="incomingAttachments"
                                        multiple
                                        accept=".pdf,.docx,.xls,.xlsx,.pptx,.txt,.md,.csv,.json,.xml,.log,.yml,.yaml,.jpg,.jpeg,.png,.webp,.gif"
                                        x-on:change.capture="
                                            uploadError = '';
                                            if (Array.from($el.files).some(file => file.size > 10 * 1024 * 1024)) {
                                                $event.stopImmediatePropagation();
                                                $el.value = '';
                                                uploadError = 'Ukuran lampiran maksimal 10 MB per file.';
                                            }
                                        "
                                        x-on:livewire-upload-start="uploading = true; uploadError = ''"
                                        x-on:livewire-upload-finish="uploading = false; $el.value = ''"
                                        x-on:livewire-upload-cancel="uploading = false; $el.value = ''"
                                        x-on:livewire-upload-error="uploading = false; uploadError = 'Gagal mengunggah file. Coba unggah kembali.'; $el.value = ''"
                                        wire:loading.attr="disabled"
                                        wire:target="modelSelection,newThread,selectThread,deleteThread,send,regenerate"
                                        x-bind:disabled="switchingThread || $wire.answerSource === 'personal'"
                                    >
                                    <x-filament::icon icon="heroicon-o-paper-clip" class="ik-ai-attach-icon" aria-hidden="true" />
                                    <span class="ik-ai-visually-hidden">Lampirkan file</span>
                                </label>
                            </div>
                            <button
                                class="ik-ai-primary-button"
                                type="submit"
                                x-ref="submitButton"
                                aria-label="Kirim pertanyaan"
                                wire:key="ai-send-{{ (int) ($selectedModelAvailable && $remainingTokens > 0) }}"
                                x-bind:disabled="uploading || switchingThread || @js(! $selectedModelAvailable || $remainingTokens === 0)"
                                wire:loading.attr="disabled"
                                wire:target="modelSelection,newThread,selectThread,deleteThread,send,regenerate"
                            >
                                <x-filament::icon icon="heroicon-o-arrow-up" class="ik-ai-send-icon" aria-hidden="true" />
                                <span class="ik-ai-send-label" role="status">
                                    <span x-show="!uploading" wire:loading.remove wire:target="send,regenerate">Kirim</span>
                                    <span x-show="uploading" x-cloak>Mengunggah lampiran…</span>
                                    <span wire:loading wire:target="send,regenerate">Mengirim&hellip;</span>
                                </span>
                            </button>
                        </div>
                        <p class="ik-ai-help" id="ai-answer-source-help" aria-live="polite"
                            @if ($personalSourcesAllowed && $personalSourceCount > 0)
                                x-show="$wire.responseMode === 'image' || $wire.answerSource === 'personal'" x-cloak
                            @endif
                        >
                            @if (! $personalSourcesAllowed)
                                Master Tanya Aku menonaktifkan sumber pribadi untuk penyedia ini.
                            @elseif ($personalSourceCount === 0 && $hasPendingSources)
                                Tanya Aku sedang membaca PDF Anda. Pilihan sumber pribadi akan tersedia setelah selesai.
                            @elseif ($personalSourceCount === 0 && $hasFailedSources)
                                Tanya Aku gagal membaca PDF Anda. Periksa dokumennya di Sumber Saya.
                            @elseif ($personalSourceCount === 0)
                                Tambahkan dokumen di Sumber Saya untuk bertanya dengan referensi.
                            @else
                                <span x-show="$wire.responseMode === 'image'" x-cloak>Sumber pribadi tersedia untuk jawaban teks.</span>
                                <span x-show="$wire.answerSource === 'personal'" x-cloak>WorkDesk mengirim potongan yang relevan dari Sumber Saya ke {{ $providerLabel }}. Gunakan pertanyaan teks tanpa lampiran.</span>
                            @endif
                        </p>
                        @error('answerSource')
                            <p class="ik-ai-error" role="alert">{{ $message }}</p>
                        @enderror
                    </form>
                </div>
            </div>
        @endif
    </section>
</x-filament-panels::page>
