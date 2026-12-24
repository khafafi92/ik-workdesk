@php
    $section = $post['section'] ?? 'news';
    $category = $post['sub_section'] ?? '';
    $isSchedule = $section === 'hse' && $category === \App\Models\PortalApcaPost::HSE_SCHEDULE;
    $isGallery = isset(\App\Models\PortalApcaPost::galleryCategories($section)[$category]);
    $isQms = $section === 'qms';
    $supportsVideoLink = \App\Models\PortalApcaPost::supportsVideoLink($section, $category);
    $supportsMultipleDocuments = ! $postId && \App\Models\PortalApcaPost::supportsDocuments($section, $category);
    $multipleDocuments = $supportsMultipleDocuments && count($qmsDocuments) > 1;
    $hasTipsAttachment = $category === 'informasi_tips' && ($qmsDocuments || $attachment || $existingAttachmentName);
    $textRequired = ! ($isSchedule || $isGallery || $isQms || $supportsVideoLink || $hasTipsAttachment);
@endphp

<section class="scm-panel pa-editor" aria-labelledby="pa-editor-title"
    x-data="{
        uploadingDocuments: false,
        documentUploadError: false,
        async uploadDocuments(input) {
            const files = Array.from(input.files);
            if (files.length === 0) return;
            this.uploadingDocuments = true;
            this.documentUploadError = false;
            try {
                for (let index = 0; index < files.length; index += 10) {
                    const group = files.slice(index, index + 10);
                    await new Promise((resolve, reject) => {
                        $wire.uploadMultiple('qmsDocuments', group, paths => {
                            if (paths.length === group.length) resolve();
                            else reject();
                        }, reject, undefined, reject, index > 0);
                    });
                }
            } catch {
                this.documentUploadError = true;
                input.value = '';
                await $wire.set('qmsDocuments', []).catch(() => {});
            } finally {
                this.uploadingDocuments = false;
            }
        },
    }"
    x-on:portal-editor-opened.window="documentUploadError = false; $nextTick(() => $refs.heading.focus())">
    <h2 id="pa-editor-title" x-ref="heading" tabindex="-1">{{ $postId ? 'Ubah Konten' : 'Tambah Konten' }}</h2>
    <form wire:submit="savePost" class="pa-editor-form"
        x-on:submit.capture="if (uploadingDocuments || (documentUploadError && $refs.qmsDocumentPicker)) { $event.preventDefault(); $event.stopImmediatePropagation(); }">
        <fieldset class="pa-editor-group" x-bind:disabled="uploadingDocuments" wire:loading.attr="disabled" wire:target="savePost,newPost,editPost">
            <legend>Detail konten</legend>
            <div class="scm-grid pa-editor-fields">
                <x-scm.select model="post.section" label="Kanal" :options="$sections" :live="true" required />
                @if($subSections)
                    <x-scm.select wire:key="pa-category-{{ $section }}" model="post.sub_section" label="Kategori" :options="$subSections" placeholder="Umum" :live="in_array($section, ['hse', 'pojok_serba_serbi', 'qms'], true)" />
                @endif
                @if($isQms)
                    <x-scm.select model="post.qms_group" label="Kelompok dokumen" :options="\App\Models\PortalApcaPost::QMS_GROUPS" placeholder="Umum" />
                @endif
                @unless($multipleDocuments)
                <x-scm.field model="post.title" label="Judul" maxlength="255" :required="! $supportsMultipleDocuments || $qmsDocuments === []" />
                <x-scm.field model="post.summary" label="Ringkasan" maxlength="1000" multiline help="Opsional. Ringkasan muncul di daftar konten dan di bawah judul." />
                <div class="scm-field">
                    <label for="scm-post-content">{{ $isGallery ? 'Keterangan kegiatan' : ($isQms ? 'Keterangan dokumen' : 'Isi konten') }}{{ $textRequired ? ' *' : '' }}</label>
                    <textarea id="scm-post-content" rows="5" wire:model="post.content" @required($textRequired)></textarea>
                </div>
                @if($supportsVideoLink)
                    <x-scm.field model="post.video_url" label="Tautan video 1" type="url" maxlength="2048" help="Tempel tautan video, misalnya dari YouTube atau Google Drive." />
                    @error('video_url')<p class="pa-media-error" role="alert">{{ $message }}</p>@enderror
                    <x-scm.field model="post.video_url_2" label="Tautan video 2" type="url" maxlength="2048" help="Opsional. Tambahkan tautan video lain dari acara ini." />
                    @error('video_url_2')<p class="pa-media-error" role="alert">{{ $message }}</p>@enderror
                @endif
                @endunless
            </div>
        </fieldset>

        @if($isSchedule)
            <fieldset class="pa-editor-group" wire:loading.attr="disabled" wire:target="savePost,newPost,editPost" wire:key="pa-editor-schedule">
                <legend>Jadwal pemeriksaan</legend>
                <div class="scm-grid pa-editor-schedule">
                    <x-scm.field model="post.event_start_date" label="Tanggal mulai" type="date" :required="! $postId" />
                    <x-scm.field model="post.event_end_date" label="Tanggal selesai" type="date" />
                    <x-scm.field model="post.event_start_time" label="Jam mulai (WIB)" type="time" :required="! $postId" />
                    <x-scm.field model="post.event_end_time" label="Jam selesai (WIB)" type="time" :required="! $postId" />
                    <x-scm.field model="post.event_location" label="Lokasi" maxlength="255" :required="! $postId" />
                </div>
            </fieldset>
        @endif

        <fieldset class="pa-editor-group" wire:loading.attr="disabled" wire:target="savePost,newPost,editPost">
            <legend>Foto dan lampiran</legend>
            <div class="pa-editor-media">
                @unless($multipleDocuments)
                <div class="scm-field">
                    <label for="pa-editor-photos">{{ $isGallery ? 'Unggah foto kegiatan' : 'Foto' }}</label>
                    <input id="pa-editor-photos" type="file" wire:model="photos" multiple accept=".jpg,.jpeg,.png,.webp" aria-describedby="pa-photos-help">
                    <p class="scm-help" id="pa-photos-help">Pilih hingga 12 foto sekaligus. Format JPG, PNG, atau WebP, maksimal 10 MB per foto. Foto pertama menjadi sampul.</p>
                    <p wire:loading wire:target="photos" role="status">Mengunggah foto…</p>
                    @if($errors->has('photos') || $errors->has('photos.*'))
                        <p class="pa-media-error" role="alert">{{ $errors->first('photos') ?: $errors->first('photos.*') }}</p>
                    @endif
                    @if(($editingPost?->photos ?? []) || $photos)
                        <ul class="pa-editor-thumbs" aria-label="Pratinjau foto">
                            @foreach($editingPost?->photos ?? [] as $photo)
                                <li wire:key="pa-photo-{{ $photo['id'] }}">
                                    <img src="{{ $editingPost->photoUrl($photo) }}" alt="" loading="lazy">
                                    <span>{{ $photo['name'] }}</span>
                                    <button type="button" wire:click="removeExistingPhoto('{{ $photo['id'] }}')" wire:confirm="Hapus foto ini?" aria-label="Hapus foto {{ $photo['name'] }}">Hapus</button>
                                </li>
                            @endforeach
                            @foreach($photos as $upload)
                                @if($upload instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
                                    <li wire:key="pa-upload-{{ $upload->getFilename() }}">
                                        @if(in_array($upload->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) && $upload->isPreviewable())
                                            <img src="{{ $upload->temporaryUrl() }}" alt="" loading="lazy">
                                        @endif
                                        <span>{{ $upload->getClientOriginalName() }}</span>
                                        <button type="button" wire:click="removePendingPhoto(@js($upload->getFilename()))"
                                            aria-label="Buang pilihan foto {{ $upload->getClientOriginalName() }}">Buang</button>
                                    </li>
                                @endif
                            @endforeach
                        </ul>
                    @endif
                </div>
                @endunless
                <div class="scm-field">
                    <label for="scm-post-attachment">{{ $supportsVideoLink ? 'Lampiran tambahan' : ($isGallery ? 'Lampiran atau video' : 'Lampiran') }}</label>
                    <input id="scm-post-attachment" wire:key="pa-attachment-{{ $supportsMultipleDocuments ? 'multiple' : 'single' }}" type="file" @if($supportsMultipleDocuments) multiple x-ref="qmsDocumentPicker" x-on:change="uploadDocuments($el)" x-bind:disabled="uploadingDocuments" @else wire:model="attachment" @endif accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.webp{{ $supportsVideoLink ? '' : ',.mp4,.webm,.mov,.m4v' }}" aria-describedby="pa-attachment-help">
                    @if($supportsMultipleDocuments)
                        <p class="scm-help" id="pa-attachment-help">Untuk beberapa dokumen, pilih PDF, Word, Excel, atau PowerPoint. Maksimal 10 MB per dokumen dan 50 MB total. Nama setiap file menjadi judul dokumennya.</p>
                        <p x-cloak x-show="uploadingDocuments" role="status">Mengunggah dokumen…</p>
                        <p x-cloak x-show="documentUploadError" class="pa-media-error" role="alert">Unggahan belum lengkap. Pilih kembali dokumen yang ingin diunggah.</p>
                        @if($qmsDocuments)<p class="scm-help" x-show="!documentUploadError">{{ count($qmsDocuments) }} file siap disimpan.</p>@endif
                    @else
                    <p class="scm-help" id="pa-attachment-help">{{ $supportsVideoLink ? 'Satu file tambahan' : 'Opsional' }}, maksimal 50 MB. Mendukung PDF, Word, Excel, PowerPoint{{ $supportsVideoLink ? ', dan foto' : ', foto, dan video' }}. PDF dapat dibuka langsung dari portal.</p>
                    <p wire:loading wire:target="attachment" role="status">Mengunggah lampiran…</p>
                    @endif
                    @if($attachment instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
                        <p class="scm-help">Siap disimpan · {{ $attachment->getClientOriginalName() }}</p>
                    @endif
                    @error('attachment')
                        <p class="pa-media-error" role="alert">{{ $message }}</p>
                    @enderror
                    @if($errors->has('qmsDocuments') || $errors->has('qmsDocuments.*'))
                        <p class="pa-media-error" role="alert">{{ $errors->first('qmsDocuments') ?: $errors->first('qmsDocuments.*') }}</p>
                    @endif
                    @if($existingAttachmentName)
                        <div class="scm-actions">
                            <span>{{ $existingAttachmentName }}</span>
                            <button type="button" wire:click="removeExistingAttachment" wire:confirm="Hapus lampiran ini?">Hapus lampiran</button>
                        </div>
                    @endif
                </div>
            </div>
        </fieldset>

        <div class="pa-editor-publish">
            <x-scm.check model="post.is_published" label="Publikasikan di Portal Apca Group" />
            @unless($multipleDocuments)<x-scm.check model="post.is_pinned" label="Sematkan di atas" />@endunless
        </div>

        <div class="scm-actions">
            <x-filament::button type="submit" x-bind:disabled="uploadingDocuments || (documentUploadError && $refs.qmsDocumentPicker)" wire:loading.attr="disabled" wire:target="savePost,photos,attachment,qmsDocuments,newPost,editPost">Simpan Konten</x-filament::button>
            @if($postId)
                <button type="button" wire:click="newPost">Batal ubah</button>
            @endif
            <span wire:loading wire:target="savePost" role="status">Menyimpan konten…</span>
        </div>
    </form>
</section>
