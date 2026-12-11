@php
    $section = $post['section'] ?? 'news';
    $category = $post['sub_section'] ?? '';
    $isSchedule = $section === 'hse' && $category === \App\Models\PortalApcaPost::HSE_SCHEDULE;
    $isGallery = $section === 'hse' && isset(\App\Models\PortalApcaPost::GALLERY_CATEGORIES[$category]);
    $isQms = $section === 'qms';
    $supportsVideoLink = \App\Models\PortalApcaPost::supportsVideoLink($section, $category);
    $textRequired = ! ($isSchedule || $isGallery || $isQms || $supportsVideoLink);
@endphp

<section class="scm-panel pa-editor" aria-labelledby="pa-editor-title" x-data
    x-on:portal-editor-opened.window="$nextTick(() => $refs.heading.focus())">
    @unless($postId)
        <div class="scm-actions" role="group" aria-label="Cara menambah konten">
            <x-filament::button type="button" wire:click="newPost" :color="$bulkMode ? 'gray' : 'primary'" aria-pressed="{{ $bulkMode ? 'false' : 'true' }}">Tambah Konten</x-filament::button>
            <x-filament::button type="button" wire:click="openBulkPdfs" :color="$bulkMode ? 'primary' : 'gray'" aria-pressed="{{ $bulkMode ? 'true' : 'false' }}">Unggah beberapa PDF QMS</x-filament::button>
        </div>
    @endunless
    <h2 id="pa-editor-title" x-ref="heading" tabindex="-1">{{ $postId ? 'Ubah Konten' : ($bulkMode ? 'Unggah beberapa PDF QMS' : 'Tambah Konten') }}</h2>

    @if($bulkMode)
        <form wire:submit="saveBulkPdfs" class="pa-editor-form">
            <x-scm.select model="bulkCategory" label="Kategori QMS" :options="\App\Models\PortalApcaPost::QMS_PDF_CATEGORIES" required />
            <div class="scm-field">
                <label for="pa-bulk-pdfs">File PDF</label>
                <input id="pa-bulk-pdfs" type="file" wire:model="bulkPdfs" accept=".pdf,application/pdf" aria-describedby="pa-bulk-pdfs-help" multiple>
                <p id="pa-bulk-pdfs-help" class="scm-help">Maksimal 10 PDF, 10 MB per file dan 50 MB total. Nama file menjadi judul dokumen.</p>
                <p wire:loading wire:target="bulkPdfs" role="status">Mengunggah PDF…</p>
            </div>
            <x-scm.check model="publishBulk" label="Publikasikan dokumen di Portal APCA" />
            <div class="scm-actions">
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveBulkPdfs,bulkPdfs">Simpan PDF</x-filament::button>
            </div>
        </form>
    @else
    <form wire:submit="savePost" class="pa-editor-form">
        <fieldset class="pa-editor-group" wire:loading.attr="disabled" wire:target="savePost,newPost,editPost">
            <legend>Detail konten</legend>
            <div class="scm-grid pa-editor-fields">
                <x-scm.select model="post.section" label="Kanal" :options="$sections" :live="true" required />
                @if($subSections)
                    <x-scm.select wire:key="pa-category-{{ $section }}" model="post.sub_section" label="Kategori" :options="$subSections" placeholder="Umum" :live="in_array($section, ['hse', 'pojok_serba_serbi'], true)" />
                @endif
                @if($isQms)
                    <x-scm.select model="post.qms_group" label="Kelompok dokumen" :options="\App\Models\PortalApcaPost::QMS_GROUPS" placeholder="Umum" />
                @endif
                <x-scm.field model="post.title" label="Judul" maxlength="255" required />
                <x-scm.field model="post.summary" label="Ringkasan" maxlength="1000" multiline help="Opsional. Ringkasan muncul di daftar konten dan di bawah judul." />
                <div class="scm-field">
                    <label for="scm-post-content">{{ $isGallery ? 'Keterangan kegiatan' : ($isQms ? 'Keterangan dokumen' : 'Isi konten') }}{{ $textRequired ? ' *' : '' }}</label>
                    <textarea id="scm-post-content" rows="5" wire:model="post.content" @required($textRequired)></textarea>
                </div>
                @if($supportsVideoLink)
                    <x-scm.field model="post.video_url" label="Tautan video" type="url" maxlength="2048" help="Tempel tautan video dari layanan tempat video disimpan." />
                    @error('video_url')<p class="pa-media-error" role="alert">{{ $message }}</p>@enderror
                @endif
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
                <div class="scm-field">
                    <label for="pa-editor-photos">{{ $isGallery ? 'Foto kegiatan' : 'Foto' }}</label>
                    <input id="pa-editor-photos" type="file" wire:model="photos" multiple accept=".jpg,.jpeg,.png,.webp" aria-describedby="pa-photos-help">
                    <p class="scm-help" id="pa-photos-help">JPG, PNG atau WebP. Maksimal 12 foto per unggahan, masing-masing 10 MB. Foto pertama menjadi sampul.</p>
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
                <div class="scm-field">
                    <label for="scm-post-attachment">{{ $isGallery ? 'Lampiran atau video' : 'Lampiran' }}</label>
                    <input id="scm-post-attachment" type="file" wire:model="attachment" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.webp{{ $supportsVideoLink ? '' : ',.mp4,.webm,.mov,.m4v' }}" aria-describedby="pa-attachment-help">
                    <p class="scm-help" id="pa-attachment-help">Opsional, maksimal 50 MB. Mendukung PDF, Word, Excel, PowerPoint{{ $supportsVideoLink ? ', dan foto' : ', foto, dan video' }}. PDF dapat dibuka langsung dari portal.</p>
                    <p wire:loading wire:target="attachment" role="status">Mengunggah lampiran…</p>
                    @if($attachment instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
                        <p class="scm-help">Siap disimpan · {{ $attachment->getClientOriginalName() }}</p>
                    @endif
                    @error('attachment')
                        <p class="pa-media-error" role="alert">{{ $message }}</p>
                    @enderror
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
            <x-scm.check model="post.is_published" label="Publikasikan di Portal APCA" />
            <x-scm.check model="post.is_pinned" label="Sematkan di atas" />
        </div>

        <div class="scm-actions">
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="savePost,photos,attachment,newPost,editPost">Simpan Konten</x-filament::button>
            @if($postId)
                <button type="button" wire:click="newPost">Batal ubah</button>
            @endif
            <span wire:loading wire:target="savePost" role="status">Menyimpan konten…</span>
        </div>
    </form>
    @endif
</section>
