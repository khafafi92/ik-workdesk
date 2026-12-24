<?php

namespace App\Filament\Pages;

use App\Filament\LocalizedPage as Page;
use App\Models\PortalApcaPost;
use App\Services\PortalApcaRust;
use App\Services\Scm\Access;
use Filament\Notifications\Notification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;
use UnitEnum;

class PortalApcaManage extends Page
{
    use WithFileUploads, WithPagination;

    protected static ?string $slug = 'portal-apca-manage';

    protected static ?string $title = 'Portal Apca Group';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan Sistem';

    protected string $view = 'filament.pages.portal-apca-manage';

    #[Locked]
    public int $postId = 0;

    public ?string $existingAttachmentName = null;

    public array $post = [
        'section' => 'news',
        'sub_section' => '',
        'title' => '',
        'summary' => '',
        'content' => '',
        'video_url' => '',
        'video_url_2' => '',
        'is_published' => true,
        'is_pinned' => false,
        'qms_group' => '',
        'event_start_date' => '',
        'event_end_date' => '',
        'event_start_time' => '',
        'event_end_time' => '',
        'event_location' => '',
    ];

    public $attachment = null;

    public array $photos = [];

    public array $qmsDocuments = [];

    public string $sectionFilter = '';

    public string $subSectionFilter = '';

    public string $search = '';

    public static function canAccess(): bool
    {
        return Access::has(auth()->user(), 'portal.apca.manage');
    }

    public function mount(): void
    {
        if (app(PortalApcaRust::class)->pagesEnabled()) {
            abort_unless(static::canAccess(), 403);
            $this->skipRender();
            $this->redirectRoute('portal-apca.manage');
        }
    }

    private function authorizeLegacyEditor(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_if(app(PortalApcaRust::class)->pagesEnabled(), 410);
    }

    public function updatedSectionFilter(): void
    {
        $this->subSectionFilter = '';
        $this->resetPage();
    }

    public function updatedSubSectionFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPostSection(): void
    {
        $this->post['sub_section'] = '';
        $this->reset('qmsDocuments');
    }

    public function updatedPostSubSection(): void
    {
        $this->reset('attachment', 'qmsDocuments');
    }

    public function newPost(): void
    {
        $this->authorizeLegacyEditor();
        $this->postId = 0;
        $this->existingAttachmentName = null;
        $this->reset('post', 'attachment', 'photos', 'qmsDocuments');
        $this->post['section'] = $this->sectionFilter !== '' ? $this->sectionFilter : 'news';
        $this->post['sub_section'] = $this->subSectionFilter;
        $this->resetValidation();
        $this->dispatch('portal-editor-opened');
    }

    public function editPost(int $id): void
    {
        $this->authorizeLegacyEditor();
        $record = PortalApcaPost::findOrFail($id);
        $this->postId = $record->id;
        $this->existingAttachmentName = $record->attachment_name;
        $this->post = $record->only([
            'section', 'sub_section', 'title', 'summary', 'content', 'is_published', 'is_pinned',
            'qms_group', 'event_location', 'video_url', 'video_url_2',
        ]) + [
            'event_start_date' => $record->event_start_date?->format('Y-m-d'),
            'event_end_date' => $record->event_end_date?->format('Y-m-d'),
            'event_start_time' => substr((string) $record->event_start_time, 0, 5),
            'event_end_time' => substr((string) $record->event_end_time, 0, 5),
        ];
        $this->post['sub_section'] = (string) ($this->post['sub_section'] ?? '');
        $this->reset('attachment', 'photos', 'qmsDocuments');
        $this->resetValidation();
        $this->dispatch('portal-editor-opened');
    }

    public function removeExistingAttachment(): void
    {
        $this->authorizeLegacyEditor();
        if (! $this->postId) {
            return;
        }
        $path = DB::transaction(function () {
            $record = PortalApcaPost::lockForUpdate()->findOrFail($this->postId);
            $path = $record->attachment_path;
            $record->update([
                'attachment_path' => null,
                'attachment_name' => null,
                'updated_by' => auth()->id(),
            ]);

            return $path;
        });
        if ($path) {
            Storage::disk('local')->delete($path);
        }
        $this->existingAttachmentName = null;
        Notification::make()->title('Lampiran dihapus.')->success()->send();
    }

    public function removeExistingPhoto(string $photoId): void
    {
        $this->authorizeLegacyEditor();
        abort_unless($this->postId, 404);

        $path = DB::transaction(function () use ($photoId) {
            $record = PortalApcaPost::lockForUpdate()->findOrFail($this->postId);
            $photos = collect($record->photos ?? []);
            $photo = $photos->firstWhere('id', $photoId);
            abort_unless($photo, 404);
            $record->update([
                'photos' => $photos->reject(fn (array $item) => $item['id'] === $photoId)->values()->all(),
                'updated_by' => auth()->id(),
            ]);

            return $photo['path'];
        });

        Storage::disk('local')->delete($path);
        Notification::make()->title('Foto dihapus.')->success()->send();
    }

    public function removePendingPhoto(string $filename): void
    {
        $this->authorizeLegacyEditor();

        $this->photos = array_values(array_filter($this->photos, fn ($photo) => ! (
            $photo instanceof TemporaryUploadedFile && $photo->getFilename() === $filename
        )));
        $this->resetValidation();
    }

    public function savePost(): void
    {
        $this->authorizeLegacyEditor();

        $input = $this->post;
        $input['title'] = trim((string) ($input['title'] ?? ''));
        $input['summary'] = trim((string) ($input['summary'] ?? '')) ?: null;
        $input['content'] = trim((string) ($input['content'] ?? ''));
        $input['sub_section'] = trim((string) ($input['sub_section'] ?? '')) ?: null;

        $section = $input['section'] ?? '';
        $attachment = $this->attachment;
        if ($this->qmsDocuments !== []) {
            if ($this->postId || ! PortalApcaPost::supportsDocuments($section, $input['sub_section']) || $attachment) {
                throw ValidationException::withMessages(['qmsDocuments' => 'Untuk mengunggah beberapa dokumen, pilih Tambah Konten di QMS atau Informasi & Tips Menarik.']);
            }
            if (count($this->qmsDocuments) > 1) {
                $this->saveDocuments($section, $input['sub_section']);

                return;
            }
            $this->validate(['qmsDocuments.0' => ['required', 'file']]);
            $attachment = $this->qmsDocuments[0];
            if ($input['title'] === '') {
                $input['title'] = $this->attachmentTitle($attachment->getClientOriginalName());
            }
        }
        $allowedSubSections = array_keys(PortalApcaPost::SUB_SECTIONS[$section] ?? []);
        $isSchedule = $section === 'hse' && $input['sub_section'] === PortalApcaPost::HSE_SCHEDULE;
        $isGallery = isset(PortalApcaPost::galleryCategories($section)[$input['sub_section']]);
        $supportsVideoLink = PortalApcaPost::supportsVideoLink($section, $input['sub_section']);
        foreach (['video_url', 'video_url_2'] as $field) {
            $value = $supportsVideoLink ? ($input[$field] ?? null) : null;
            $value = is_string($value) ? trim($value) : $value;
            $input[$field] = $value === '' ? null : $value;
        }
        $eventFields = ['event_start_date', 'event_end_date', 'event_start_time', 'event_end_time', 'event_location'];
        foreach ($eventFields as $field) {
            $input[$field] = $isSchedule ? (trim((string) ($input[$field] ?? '')) ?: null) : null;
        }
        $input['qms_group'] = $section === 'qms' ? (($input['qms_group'] ?? '') ?: null) : null;
        $requireSchedule = $isSchedule && (! $this->postId || array_filter(array_intersect_key($input, array_flip($eventFields))));

        $data = Validator::make($input, [
            'section' => ['required', Rule::in(array_keys(PortalApcaPost::SECTIONS))],
            'sub_section' => ['nullable', Rule::in($allowedSubSections)],
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'content' => [$isGallery || $isSchedule || PortalApcaPost::supportsDocuments($section, $input['sub_section']) || filled($input['video_url']) ? 'nullable' : 'required', 'string'],
            'video_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'video_url_2' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'is_published' => ['required', 'boolean'],
            'is_pinned' => ['required', 'boolean'],
            'qms_group' => ['nullable', Rule::in(array_keys(PortalApcaPost::QMS_GROUPS))],
            'event_start_date' => [$requireSchedule ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'event_end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:event_start_date'],
            'event_start_time' => [$requireSchedule ? 'required' : 'nullable', 'date_format:H:i'],
            'event_end_time' => [$requireSchedule ? 'required' : 'nullable', 'date_format:H:i', 'after:event_start_time'],
            'event_location' => [$requireSchedule ? 'required' : 'nullable', 'string', 'max:255'],
        ], [], [
            'section' => 'kanal', 'sub_section' => 'kategori', 'title' => 'judul',
            'summary' => 'ringkasan', 'content' => 'isi konten', 'video_url' => 'tautan video 1',
            'video_url_2' => 'tautan video 2', 'qms_group' => 'kelompok dokumen',
            'event_start_date' => 'tanggal mulai', 'event_end_date' => 'tanggal selesai',
            'event_start_time' => 'jam mulai', 'event_end_time' => 'jam selesai', 'event_location' => 'lokasi',
        ])->validate();

        $attachmentTypes = PortalApcaPost::QMS_DOCUMENT_TYPES.',jpg,jpeg,png,webp'.($supportsVideoLink ? '' : ',mp4,webm,mov,m4v');
        $this->validate([
            ($this->qmsDocuments === [] ? 'attachment' : 'qmsDocuments.0') => ['nullable', 'file', 'mimes:'.$attachmentTypes, 'max:51200'],
            'photos' => ['array', 'max:12'],
            'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [], ['attachment' => 'lampiran', 'photos' => 'foto', 'photos.*' => 'foto']);

        $storedPaths = [];
        $replacedAttachment = null;
        try {
            DB::transaction(function () use ($data, $attachment, &$storedPaths, &$replacedAttachment): void {
                $record = $this->postId ? PortalApcaPost::lockForUpdate()->findOrFail($this->postId) : new PortalApcaPost;
                $record->fill($data);
                $photos = $record->photos ?? [];

                if ($record->sub_section === 'informasi_tips' && $record->content === '' && ! $record->attachment_path && ! $attachment) {
                    throw ValidationException::withMessages(['content' => 'Isi konten atau pilih lampiran.']);
                }

                if ($record->is_published && $record->content === '' && ! $record->event_start_date
                    && ! $record->video_url && ! $record->video_url_2 && ! $record->attachment_path && ! $attachment && ! $photos && ! $this->photos) {
                    throw ValidationException::withMessages(['content' => 'Tambahkan isi, tautan video, foto, atau lampiran sebelum menerbitkan.']);
                }

                if (! $record->exists) {
                    $record->slug = $this->nextSlug($data['title']);
                    $record->created_by = auth()->id();
                }

                if ($data['is_published'] && ! $record->published_at) {
                    $record->published_at = now();
                }

                if ($attachment) {
                    $path = $attachment->store('portal-apca-attachments', 'local');
                    if (! $path) {
                        throw ValidationException::withMessages(['attachment' => 'Lampiran gagal disimpan. Coba unggah lagi.']);
                    }
                    $storedPaths[] = $path;
                    $replacedAttachment = $record->attachment_path;
                    $record->attachment_path = $path;
                    $record->attachment_name = $attachment->getClientOriginalName();
                }

                foreach ($this->photos as $upload) {
                    $path = $upload->store('portal-apca-photos', 'local');
                    if (! $path) {
                        throw ValidationException::withMessages(['photos' => 'Foto gagal disimpan. Coba unggah lagi.']);
                    }
                    $storedPaths[] = $path;
                    $photos[] = ['id' => (string) Str::uuid(), 'path' => $path, 'name' => $upload->getClientOriginalName()];
                }

                $record->photos = $photos ?: null;
                $record->updated_by = auth()->id();
                $record->save();
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);
            throw $exception;
        }
        if ($replacedAttachment) {
            Storage::disk('local')->delete($replacedAttachment);
        }

        $this->newPost();
        Notification::make()->title('Konten Portal Apca Group tersimpan.')->success()->send();
    }

    private function saveDocuments(string $section, ?string $category): void
    {
        $types = PortalApcaPost::QMS_DOCUMENT_TYPES;
        $this->validate([
            'qmsDocuments' => ['required', 'array'],
            'qmsDocuments.*' => ['required', 'file', 'extensions:'.$types, 'mimes:'.$types, 'max:10240'],
            'post.sub_section' => ['nullable', Rule::in(array_keys(PortalApcaPost::SUB_SECTIONS[$section]))],
            'post.qms_group' => [Rule::excludeIf($section !== 'qms'), 'nullable', Rule::in(array_keys(PortalApcaPost::QMS_GROUPS))],
            'post.is_published' => ['required', 'boolean'],
        ], [], ['qmsDocuments' => 'daftar dokumen', 'qmsDocuments.*' => 'dokumen', 'post.sub_section' => 'kategori', 'post.qms_group' => 'kelompok dokumen']);

        if (collect($this->qmsDocuments)->sum(fn ($document): int => $document->getSize()) > 50 * 1024 * 1024) {
            throw ValidationException::withMessages(['qmsDocuments' => 'Ukuran total dokumen maksimal 50 MB per unggahan.']);
        }

        $published = (bool) $this->post['is_published'];
        $group = $section === 'qms' ? (($this->post['qms_group'] ?? '') ?: null) : null;
        $storedPaths = [];
        try {
            DB::transaction(function () use ($section, $category, $group, $published, &$storedPaths): void {
                foreach ($this->qmsDocuments as $document) {
                    $title = $this->attachmentTitle($document->getClientOriginalName());
                    $path = $document->store('portal-apca-attachments', 'local');
                    if (! $path) {
                        throw ValidationException::withMessages(['qmsDocuments' => 'Dokumen gagal disimpan. Coba unggah lagi.']);
                    }
                    $storedPaths[] = $path;

                    PortalApcaPost::create([
                        'section' => $section, 'sub_section' => $category, 'qms_group' => $group, 'title' => $title, 'slug' => $this->nextSlug($title),
                        'content' => '', 'is_published' => $published, 'published_at' => $published ? now() : null,
                        'attachment_path' => $path, 'attachment_name' => Str::limit($title, 250, '').'.'.$document->getClientOriginalExtension(),
                        'created_by' => auth()->id(), 'updated_by' => auth()->id(),
                    ]);
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);
            throw $exception;
        }

        $count = count($this->qmsDocuments);
        $this->sectionFilter = $section;
        $this->subSectionFilter = $category ?? '';
        $this->search = '';
        $this->resetPage();
        $this->newPost();
        Notification::make()->title("{$count} dokumen tersimpan.")->success()->send();
    }

    private function attachmentTitle(string $filename): string
    {
        return Str::limit(trim(pathinfo($filename, PATHINFO_FILENAME)), 251, '') ?: 'Dokumen';
    }

    private function nextSlug(string $title): string
    {
        $baseSlug = substr(Str::slug($title), 0, 235) ?: 'portal-apca';
        $slug = $baseSlug;
        $counter = 2;
        while (PortalApcaPost::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function togglePublish(int $id): void
    {
        $this->authorizeLegacyEditor();
        $record = PortalApcaPost::findOrFail($id);
        $next = ! $record->is_published;
        $record->update([
            'is_published' => $next,
            'published_at' => $next ? ($record->published_at ?? now()) : $record->published_at,
            'updated_by' => auth()->id(),
        ]);

        Notification::make()
            ->title($next ? 'Konten dipublikasikan.' : 'Konten dijadikan draft.')
            ->success()
            ->send();
    }

    public function deletePost(int $id): void
    {
        $this->authorizeLegacyEditor();
        $paths = DB::transaction(function () use ($id) {
            $record = PortalApcaPost::lockForUpdate()->findOrFail($id);
            $paths = array_column($record->photos ?? [], 'path');
            if ($record->attachment_path) {
                $paths[] = $record->attachment_path;
            }
            $record->delete();

            return $paths;
        });
        Storage::disk('local')->delete($paths);

        if ($this->postId === $id) {
            $this->newPost();
        }

        Notification::make()->title('Konten Portal Apca Group dihapus.')->success()->send();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $missing = ! Schema::hasTable('portal_apca_posts');

        $filterSubSections = $this->sectionFilter !== ''
            ? (PortalApcaPost::SUB_SECTIONS[$this->sectionFilter] ?? [])
            : [];

        $posts = $missing
            ? new LengthAwarePaginator([], 0, 15)
            : PortalApcaPost::query()
                ->when($this->sectionFilter !== '', fn ($query) => $query->where('section', $this->sectionFilter))
                ->when($this->subSectionFilter !== '', function ($query): void {
                    if (in_array($this->subSectionFilter, ['info_hse', 'gallery_hse'], true)) {
                        $query->where('sub_section', 'like', "{$this->subSectionFilter}%");
                    } else {
                        $query->where('sub_section', $this->subSectionFilter);
                    }
                })
                ->when(trim($this->search) !== '', fn ($query) => $query->where(fn ($scope) => $scope
                    ->where('title', 'like', '%'.trim($this->search).'%')
                    ->orWhere('summary', 'like', '%'.trim($this->search).'%')))
                ->orderByDesc('is_pinned')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(15);

        return [
            'posts' => $posts,
            'sections' => PortalApcaPost::SECTIONS,
            'filterSubSections' => $filterSubSections,
            'subSections' => PortalApcaPost::SUB_SECTIONS[$this->post['section'] ?? 'news'] ?? [],
            'editingPost' => $this->postId && ! $missing ? PortalApcaPost::find($this->postId) : null,
            'missing' => $missing,
        ];
    }
}
