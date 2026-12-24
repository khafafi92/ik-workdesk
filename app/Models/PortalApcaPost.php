<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PortalApcaPost extends Model
{
    public const QMS_DOCUMENT_TYPES = 'pdf,doc,docx,xls,xlsx,ppt,pptx';

    public const SECTIONS = [
        'project_info' => 'Project Info',
        'news' => 'News',
        'hse' => 'HSE',
        'qms' => 'QMS',
        'marketing_tools' => 'Marketing Tools',
        'about_portal' => 'About Portal',
        'pojok_serba_serbi' => 'Pojok Serba Serbi',
    ];

    public const HSE_SCHEDULE = 'info_hse_jadwal_pemeriksaan';

    public const PHOTO_GALLERY = 'photo_gallery';

    public const PHOTO_GALLERY_CATEGORIES = [
        'gallery_other_event' => 'Other Event',
        'gallery_project' => 'Project',
    ];

    public const GALLERY_CATEGORIES = [
        'gallery_hse_fire_drill' => 'Fire Drill',
        'gallery_hse_safety_induction' => 'Safety Induction',
        'gallery_hse_donor_darah' => 'Donor Darah',
        'gallery_hse_hse_award' => 'HSE Award',
        'gallery_hse_inspeksi_k3' => 'Inspeksi K3',
        'gallery_hse_pemeriksaan_bulanan' => 'Pemeriksaan Bulanan',
        'gallery_hse_training_apar' => 'Training APAR',
        'gallery_hse_toolbox_meeting' => 'Toolbox Meeting',
        'gallery_hse_training_hydrant' => 'Training Hydrant',
        'gallery_hse' => 'Dokumentasi Umum',
    ];

    public const QMS_GROUPS = [
        'k3l' => 'K3L',
        'konstruksi' => 'Konstruksi',
        'mutu' => 'Mutu',
    ];

    public const SUB_SECTIONS = [
        'project_info' => [
            'project_apca' => 'Project APCA',
            'project_kpmog' => 'Project KPMOG',
        ],
        'news' => [],
        'hse' => [
            'info_hse' => 'Info HSE (Umum)',
            self::HSE_SCHEDULE => 'Info HSE · Jadwal Pemeriksaan Karyawan',
            'info_hse_donor_darah' => 'Info HSE · Surat Instruksi Aksi Donor Darah',
            'info_hse_program' => 'Info HSE · Program HSE',
            ...self::GALLERY_CATEGORIES,
        ],
        'qms' => [
            'pedoman_apca' => 'Pedoman · Pedoman APCA',
            'pedoman_kpmog' => 'Pedoman · Pedoman KPMOG',
            'prosedur_apca' => 'Prosedur Perusahaan · Prosedur APCA',
            'prosedur_kpmog' => 'Prosedur Perusahaan · Prosedur KPMOG',
            'instruksi_kerja_apca' => 'Instruksi Kerja · Instruksi Kerja APCA',
            'instruksi_kerja_kpmog' => 'Instruksi Kerja · Instruksi Kerja KPMOG',
            'kebijakan_apca' => 'Kebijakan Perusahaan · Kebijakan APCA',
            'kebijakan_kpmog' => 'Kebijakan Perusahaan · Kebijakan KPMOG',
            'form_apca' => 'Formulir · Form APCA',
            'form_kpmog' => 'Formulir · Form KPMOG',
        ],
        'marketing_tools' => [
            'company_kpmog' => 'KPMOG General Company',
            'company_apca' => 'APCA General Company',
            'steel_guide' => 'Manual Guide Penggunaan Marketing Tools Steel Solution',
            'steel_solution' => 'MT Steel Solution',
        ],
        'about_portal' => [],
        'pojok_serba_serbi' => [
            'informasi_tips' => 'Informasi & Tips Menarik',
            'gallery_other_event' => 'Photo Gallery · Other Event',
            'gallery_project' => 'Photo Gallery · Project',
        ],
    ];

    public const MENU_GROUPS = [
        'project_info' => [
            ['label' => 'Project APCA', 'sub' => 'project_apca'],
            ['label' => 'Project KPMOG', 'sub' => 'project_kpmog'],
        ],
        'hse' => [
            ['label' => 'Info HSE', 'items' => [
                ['label' => 'Semua Info HSE', 'sub' => 'info_hse'],
                ['label' => 'Jadwal Pemeriksaan Karyawan', 'sub' => 'info_hse_jadwal_pemeriksaan'],
                ['label' => 'Surat Instruksi Aksi Donor Darah', 'sub' => 'info_hse_donor_darah'],
                ['label' => 'Program HSE', 'sub' => 'info_hse_program'],
            ]],
            ['label' => 'Galeri HSE', 'sub' => 'gallery_hse'],
        ],
        'qms' => [
            ['label' => 'Pedoman', 'items' => [
                ['label' => 'Pedoman APCA', 'sub' => 'pedoman_apca'],
                ['label' => 'Pedoman KPMOG', 'sub' => 'pedoman_kpmog'],
            ]],
            ['label' => 'Prosedur Perusahaan', 'items' => [
                ['label' => 'Prosedur APCA', 'sub' => 'prosedur_apca'],
                ['label' => 'Prosedur KPMOG', 'sub' => 'prosedur_kpmog'],
            ]],
            ['label' => 'Instruksi Kerja', 'items' => [
                ['label' => 'Instruksi Kerja APCA', 'sub' => 'instruksi_kerja_apca'],
                ['label' => 'Instruksi Kerja KPMOG', 'sub' => 'instruksi_kerja_kpmog'],
            ]],
            ['label' => 'Kebijakan Perusahaan', 'items' => [
                ['label' => 'Kebijakan APCA', 'sub' => 'kebijakan_apca'],
                ['label' => 'Kebijakan KPMOG', 'sub' => 'kebijakan_kpmog'],
            ]],
            ['label' => 'Formulir', 'items' => [
                ['label' => 'Form APCA', 'sub' => 'form_apca'],
                ['label' => 'Form KPMOG', 'sub' => 'form_kpmog'],
            ]],
        ],
        'pojok_serba_serbi' => [
            ['label' => 'Informasi & Tips Menarik', 'sub' => 'informasi_tips'],
            ['label' => 'Photo Gallery', 'sub' => self::PHOTO_GALLERY],
        ],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'is_pinned' => 'boolean',
            'views_count' => 'integer',
            'published_at' => 'datetime',
            'photos' => 'array',
            'event_start_date' => 'date',
            'event_end_date' => 'date',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeWithoutWorkInstructions(Builder $query): Builder
    {
        return $query->where(fn (Builder $posts) => $posts
            ->where('section', '!=', 'qms')
            ->orWhereNull('sub_section')
            ->orWhereNotIn('sub_section', ['instruksi_kerja', 'instruksi_kerja_apca', 'instruksi_kerja_kpmog']));
    }

    public function sectionLabel(): string
    {
        return self::SECTIONS[$this->section] ?? strtoupper($this->section);
    }

    public function subSectionLabel(): ?string
    {
        if (! $this->sub_section) {
            return null;
        }

        return self::SUB_SECTIONS[$this->section][$this->sub_section] ?? $this->sub_section;
    }

    public function isImageAttachment(): bool
    {
        if (! $this->attachment_path) {
            return false;
        }

        $ext = strtolower(pathinfo($this->attachment_name ?: $this->attachment_path, PATHINFO_EXTENSION));

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }

    public function isPdfAttachment(): bool
    {
        if (! $this->attachment_path) {
            return false;
        }

        $ext = strtolower(pathinfo($this->attachment_name ?: $this->attachment_path, PATHINFO_EXTENSION));

        return $ext === 'pdf';
    }

    public function isVideoAttachment(): bool
    {
        if (! $this->attachment_path) {
            return false;
        }

        $ext = strtolower(pathinfo($this->attachment_name ?: $this->attachment_path, PATHINFO_EXTENSION));

        return in_array($ext, ['mp4', 'webm', 'mov', 'm4v'], true);
    }

    public static function supportsDocuments(string $section, ?string $subSection): bool
    {
        return $section === 'qms' || ($section === 'pojok_serba_serbi' && $subSection === 'informasi_tips');
    }

    public static function supportsVideoLink(string $section, ?string $subSection): bool
    {
        return $section === 'pojok_serba_serbi' && isset(self::PHOTO_GALLERY_CATEGORIES[$subSection]);
    }

    public static function galleryCategories(?string $section): array
    {
        return match ($section) {
            'hse' => self::GALLERY_CATEGORIES,
            'pojok_serba_serbi' => self::PHOTO_GALLERY_CATEGORIES,
            default => [],
        };
    }

    public function externalVideo(): array
    {
        $content = (string) $this->content;
        if (! self::supportsVideoLink($this->section, $this->sub_section)) {
            return [...self::videoDetails(null), 'content' => $content];
        }

        return self::videoDetails($this->video_url, $content);
    }

    public function externalVideos(): array
    {
        if (! self::supportsVideoLink($this->section, $this->sub_section)) {
            return [];
        }

        $first = $this->externalVideo();
        $second = self::videoDetails($this->video_url_2);

        return array_filter([
            'video' => $first['url'] ? $first : null,
            'video-2' => $second['url'] && $second['url'] !== $first['url'] ? $second : null,
        ]);
    }

    private static function videoDetails(?string $url, string $content = ''): array
    {
        $video = ['url' => null, 'embed' => null, 'provider' => null, 'thumbnail' => null, 'content' => $content];
        $url = Str::isUrl($url, ['http', 'https']) ? $url : null;
        $candidate = $url ?? trim($content);
        if ($id = self::youtubeId($candidate)) {
            return ['url' => 'https://www.youtube.com/watch?v='.$id, 'embed' => "https://www.youtube-nocookie.com/embed/{$id}?autoplay=1&playsinline=1",
                'provider' => 'YouTube', 'thumbnail' => "https://i.ytimg.com/vi/{$id}/hqdefault.jpg",
                'content' => self::youtubeId(trim($content)) === $id ? '' : $content];
        }

        if ($drive = self::driveFile($candidate)) {
            [$id, $resourceKey] = $drive;
            $base = "https://drive.google.com/file/d/{$id}";
            $query = $resourceKey ? '?resourcekey='.$resourceKey : '';

            return ['url' => $base.'/view'.$query, 'embed' => $base.'/preview'.$query, 'provider' => 'Google Drive',
                'thumbnail' => "https://drive.google.com/thumbnail?id={$id}&sz=w640".($resourceKey ? '&resourcekey='.$resourceKey : ''),
                'content' => trim($content) === $candidate ? '' : $content];
        }

        return [...$video, 'url' => $url];
    }

    private static function youtubeId(string $candidate): ?string
    {
        if (! Str::isUrl($candidate, ['http', 'https'])) {
            return null;
        }

        $parts = parse_url($candidate);
        $host = strtolower($parts['host'] ?? '');
        $segments = explode('/', ltrim($parts['path'] ?? '', '/'));
        $page = $segments[0];
        $id = null;

        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            if ($page === 'watch') {
                parse_str($parts['query'] ?? '', $query);
                $id = $query['v'] ?? null;
            } elseif (in_array($page, ['shorts', 'live', 'embed'], true)) {
                $id = $segments[1] ?? null;
            }
        } elseif ($host === 'youtu.be' || $host === 'www.youtu.be') {
            $id = $page;
        }

        return is_string($id) && preg_match('/\A[A-Za-z0-9_-]{11}\z/', $id) ? $id : null;
    }

    private static function driveFile(string $candidate): ?array
    {
        if (! Str::isUrl($candidate, ['http', 'https'])) {
            return null;
        }

        $parts = parse_url($candidate);
        if (strtolower($parts['host'] ?? '') !== 'drive.google.com') {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);
        $path = $parts['path'] ?? '';
        $id = preg_match('~\A/file/d/([A-Za-z0-9_-]+)(?:/(?:view|preview))?/?\z~', $path, $matches)
            ? $matches[1] : (in_array($path, ['/open', '/uc'], true) ? ($query['id'] ?? null) : null);
        if (! is_string($id) || ! preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $id)) {
            return null;
        }

        $key = $query['resourcekey'] ?? null;

        return [$id, is_string($key) && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $key) ? $key : null];
    }

    public function thumbnailUrl(): string
    {
        $videos = $this->externalVideos();

        return reset($videos)['thumbnail'] ?? $this->coverUrl();
    }

    public function coverUrl(): string
    {
        if ($photo = ($this->photos ?? [])[0] ?? null) {
            return $this->photoUrl($photo);
        }

        if ($this->isImageAttachment()) {
            return route('portal-apca.attachment', ['post' => $this, 'inline' => 1]);
        }

        $sectionCovers = [
            'project_info' => 'img/portal-apca/project_info.svg',
            'news' => 'img/portal-apca/news.svg',
            'hse' => 'img/portal-apca/hse.svg',
            'qms' => 'img/portal-apca/qms.svg',
            'marketing_tools' => 'img/portal-apca/marketing_tools.svg',
            'about_portal' => 'img/portal-apca/about_portal.svg',
            'pojok_serba_serbi' => 'img/portal-apca/pojok_serba_serbi.svg',
        ];

        return asset($sectionCovers[$this->section] ?? 'img/portal-apca/news.svg');
    }

    public function photoUrl(array $photo): string
    {
        return route('portal-apca.photo', ['post' => $this, 'photo' => $photo['id']]);
    }

    public function galleryMedia(): array
    {
        $media = $this->photos ?? [];
        if ($this->isImageAttachment() || $this->isVideoAttachment()) {
            $media[] = null;
        }
        foreach ($this->externalVideos() as $anchor => $video) {
            $media[] = ['video' => $video, 'anchor' => $anchor];
        }

        return $media;
    }

    public function isHseSchedule(): bool
    {
        return $this->section === 'hse' && $this->sub_section === self::HSE_SCHEDULE;
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
