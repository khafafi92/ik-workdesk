<?php

namespace App\Http\Controllers;

use App\Models\PortalApcaPost;
use App\Models\User;
use App\Services\PortalApcaRust;
use App\Services\Scm\Access;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PortalApcaController extends Controller
{
    private const IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public function __construct(private readonly PortalApcaRust $rust) {}

    public function index(Request $request): View|Response
    {
        if ($this->rust->pagesEnabled()) {
            return $this->rustFeed($request);
        }

        return $this->renderFeed($request, null);
    }

    public function section(Request $request, string $section): View|Response
    {
        if ($this->rust->pagesEnabled()) {
            return $this->rustFeed($request, $section);
        }

        abort_unless(array_key_exists($section, PortalApcaPost::SECTIONS), 404);

        return $this->renderFeed($request, $section);
    }

    public function show(Request $request, string $post): View|Response
    {
        if ($this->rust->pagesEnabled()) {
            return $this->rust->forward($request, '/ui/article/'.rawurlencode($post));
        }

        $canManage = Access::has(auth()->user(), 'portal.apca.manage');
        $rustSidebar = null;
        if ($this->rust->enabled()) {
            $article = $this->rust->read('/article', ['slug' => $post, 'can_manage' => $canManage]);
            $record = $this->hydratePost($article['post']);
            $record->setRelation('author', $article['author'] === null ? null : new User(['name' => $article['author']]));
            $related = $this->hydratePosts($article['related']);
            $rustSidebar = $article['sidebar'];
        } else {
            $record = $this->visiblePost($post, $canManage);
            if ($record->is_published) {
                $record->increment('views_count');
            }

            $related = PortalApcaPost::published()
                ->where('id', '!=', $record->id)
                ->where('section', $record->section)
                ->orderByDesc('is_pinned')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->limit(5)
                ->get();
        }

        return view('portal-apca.show', [
            'post' => $record,
            'related' => $related,
            'activeSection' => $record->section,
            'activeSubSection' => $record->sub_section,
            'sections' => PortalApcaPost::SECTIONS,
            'subSections' => PortalApcaPost::SUB_SECTIONS[$record->section] ?? [],
            'menuGroups' => PortalApcaPost::MENU_GROUPS,
            'canManage' => $canManage,
            ...$this->sidebar($rustSidebar),
        ]);
    }

    public function downloadAttachment(Request $request, string $post): Response
    {
        if ($this->rust->pagesEnabled()) {
            return $this->rust->forward($request, '/ui/attachment/'.rawurlencode($post), [
                'inline' => $request->boolean('inline') ? '1' : '0',
            ], file: true);
        }

        $record = $this->mediaPost($post);
        $disk = Storage::disk('local');
        abort_unless($record->attachment_path && $disk->exists($record->attachment_path), 404);

        $filename = $record->attachment_name ?: basename($record->attachment_path);

        if (
            $request->boolean('inline')
            && ($record->isImageAttachment() || $record->isPdfAttachment() || $record->isVideoAttachment())
            && in_array($disk->mimeType($record->attachment_path), [
                ...self::IMAGE_MIME_TYPES,
                'application/pdf',
                'video/mp4',
                'video/webm',
                'video/quicktime',
                'video/x-m4v',
            ], true)
        ) {
            return $disk->response($record->attachment_path, $filename);
        }

        return $disk->download($record->attachment_path, $filename);
    }

    public function showPhoto(Request $request, string $post, string $photo): Response
    {
        if ($this->rust->pagesEnabled()) {
            return $this->rust->forward($request, '/ui/photo/'.rawurlencode($post).'/'.rawurlencode($photo), file: true);
        }

        $record = $this->mediaPost($post);
        $image = collect($record->photos ?? [])->firstWhere('id', $photo);
        $disk = Storage::disk('local');
        abort_unless($image && $disk->exists($image['path']), 404);
        abort_unless(in_array($disk->mimeType($image['path']), self::IMAGE_MIME_TYPES, true), 404);

        return $disk->response($image['path'], $image['name'], [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function manage(Request $request): Response
    {
        abort_unless(Access::has($request->user(), 'portal.apca.manage'), 403);
        if (! $this->rust->pagesEnabled()) {
            abort_if($request->isMethod('POST'), 404);

            return redirect()->route('filament.admin.pages.portal-apca-manage');
        }

        $query = array_filter($request->only(['edit', 'confirm', 'section', 'sub', 'q', 'status']), 'is_scalar');
        $query['page'] = LengthAwarePaginator::resolveCurrentPage();

        return $this->rust->forward($request, '/ui/manage', $query);
    }

    private function rustFeed(Request $request, ?string $section = null): Response
    {
        $query = array_filter($request->only(['q', 'sub']), 'is_scalar');
        $query['section'] = $section;
        $query['dokumen'] = $request->boolean('dokumen') ? '1' : '0';
        $query['umum'] = $request->boolean('umum') ? '1' : '0';
        $query['page'] = LengthAwarePaginator::resolveCurrentPage();

        return $this->rust->forward($request, '/ui/feed', $query);
    }

    private function mediaPost(string $slug): PortalApcaPost
    {
        $canManage = Access::has(auth()->user(), 'portal.apca.manage');
        if ($this->rust->enabled()) {
            return $this->hydratePost($this->rust->read('/media', ['slug' => $slug, 'can_manage' => $canManage]));
        }

        return $this->visiblePost($slug, $canManage);
    }

    private function visiblePost(string $slug, bool $canManage): PortalApcaPost
    {
        return PortalApcaPost::where('slug', $slug)
            ->when(! $canManage, fn ($query) => $query->published())
            ->firstOrFail();
    }

    private function renderFeed(Request $request, ?string $section): View
    {
        $search = trim((string) $request->query('q', ''));
        $onlyDocuments = $request->boolean('dokumen');
        $homeFeed = $section === null && $search === '' && ! $onlyDocuments;
        $subSections = $section ? (PortalApcaPost::SUB_SECTIONS[$section] ?? []) : [];
        $rawSub = trim((string) $request->query('sub', ''));
        $photoGallery = $section === 'pojok_serba_serbi' && $rawSub === PortalApcaPost::PHOTO_GALLERY;
        $activeSubSection = ($photoGallery || array_key_exists($rawSub, $subSections)) ? $rawSub : null;
        $generalGallery = $activeSubSection === 'gallery_hse' && $request->boolean('umum');
        $galleryCategories = PortalApcaPost::galleryCategories($section);
        $galleryRoot = match ($section) {
            'hse' => 'gallery_hse',
            'pojok_serba_serbi' => PortalApcaPost::PHOTO_GALLERY,
            default => null,
        };
        $galleryTitle = $section === 'hse' ? 'Galeri HSE' : 'Photo Gallery';
        $isGallery = $activeSubSection !== null && ($activeSubSection === $galleryRoot || isset($galleryCategories[$activeSubSection]));
        $schedule = $activeSubSection === PortalApcaPost::HSE_SCHEDULE;
        $subSectionPrefix = ! $generalGallery && in_array($activeSubSection, ['info_hse', 'gallery_hse'], true);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $galleryOverview = $isGallery && $activeSubSection === $galleryRoot && ! $generalGallery
            && $search === '' && ! $onlyDocuments && $page === 1;

        $rustFeed = $this->rust->enabled() ? $this->rust->read('/feed', [
            'section' => $section,
            'subsection' => $activeSubSection,
            'subsection_prefix' => $subSectionPrefix,
            'documents_only' => $onlyDocuments,
            'search' => $search,
            'schedule' => $schedule,
            'gallery' => $galleryOverview,
            'page' => $page,
        ]) : null;

        $posts = $rustFeed === null
            ? $this->laravelFeed($section, $activeSubSection, $subSectionPrefix, $search, $schedule, $onlyDocuments, $homeFeed)
            : new LengthAwarePaginator($this->hydratePosts($rustFeed['posts']), $rustFeed['total'], 10, $page, [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
            ]);

        return view('portal-apca.index', [
            'posts' => $posts->withQueryString(),
            'activeSection' => $section,
            'activeSubSection' => $activeSubSection,
            'subSections' => $subSections,
            'menuGroups' => PortalApcaPost::MENU_GROUPS,
            'search' => $search,
            'onlyDocuments' => $onlyDocuments,
            'sections' => PortalApcaPost::SECTIONS,
            'galleryGroups' => $galleryOverview ? $this->galleryGroups($section, $galleryCategories, $rustFeed['gallery_albums'] ?? null) : null,
            'galleryHeading' => $isGallery ? ($activeSubSection === $galleryRoot && ! $generalGallery ? $galleryTitle : $galleryCategories[$activeSubSection]) : null,
            'galleryBack' => $isGallery && ($activeSubSection !== $galleryRoot || $generalGallery)
                ? ['url' => route('portal-apca.section', ['section' => $section, 'sub' => $galleryRoot]), 'title' => $galleryTitle]
                : null,
            'generalGallery' => $generalGallery,
            'schedule' => $schedule,
            'canManage' => Access::has(auth()->user(), 'portal.apca.manage'),
            ...$this->sidebar($rustFeed['sidebar'] ?? null, $homeFeed),
        ]);
    }

    private function laravelFeed(
        ?string $section,
        ?string $subsection,
        bool $subSectionPrefix,
        string $search,
        bool $schedule,
        bool $onlyDocuments,
        bool $homeFeed,
    ): LengthAwarePaginator {
        return PortalApcaPost::published()
            ->when($homeFeed, fn ($query) => $query->withoutWorkInstructions())
            ->when($section !== null, fn ($query) => $query->where('section', $section))
            ->when($subsection !== null, function ($query) use ($section, $subsection, $subSectionPrefix): void {
                if ($subSectionPrefix) {
                    $query->where('sub_section', 'like', "{$subsection}%");
                } elseif ($section === 'pojok_serba_serbi' && $subsection === PortalApcaPost::PHOTO_GALLERY) {
                    $query->whereIn('sub_section', array_keys(PortalApcaPost::PHOTO_GALLERY_CATEGORIES));
                } elseif ($section === 'marketing_tools') {
                    $label = PortalApcaPost::SUB_SECTIONS['marketing_tools'][$subsection];
                    $query->where(fn ($scope) => $scope->where('sub_section', $subsection)
                        ->orWhere(fn ($legacy) => $legacy->whereNull('sub_section')->where('title', $label)));
                } else {
                    $query->where('sub_section', $subsection);
                }
            })
            ->when($onlyDocuments, fn ($query) => $query->whereNotNull('attachment_path'))
            ->when($search !== '', fn ($query) => $query->where(function ($scope) use ($search): void {
                $scope->where('title', 'like', "%{$search}%")
                    ->orWhere('summary', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhere('attachment_name', 'like', "%{$search}%")
                    ->orWhere('event_location', 'like', "%{$search}%");
            }))
            ->when($schedule, fn ($query) => $query
                ->orderByRaw('CASE WHEN event_start_date IS NULL THEN 1 ELSE 0 END')
                ->orderByDesc('event_start_date'))
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(10);
    }

    private function galleryGroups(string $section, array $categories, ?array $rustAlbums): array
    {
        $groups = [];
        foreach ($categories as $category => $label) {
            $albums = $rustAlbums !== null
                ? $this->hydratePosts($rustAlbums[$category] ?? [])
                : PortalApcaPost::published()
                    ->where('section', $section)
                    ->where('sub_section', $category)
                    ->orderByRaw('CASE WHEN photos IS NOT NULL THEN 0 WHEN attachment_path IS NOT NULL THEN 1 ELSE 2 END')
                    ->orderByDesc('is_pinned')
                    ->orderByDesc('published_at')
                    ->orderByDesc('id')
                    ->limit(3)
                    ->get();

            if ($category === 'gallery_hse' && $albums->isEmpty()) {
                continue;
            }

            $media = $albums->flatMap(fn (PortalApcaPost $album) => array_map(
                fn (?array $photo) => ['album' => $album, 'photo' => $photo],
                $album->galleryMedia(),
            ))->take(3);

            $groups[$category] = compact('label', 'albums', 'media');
        }

        return $groups;
    }

    private function sidebar(?array $rustSidebar, bool $homeFeed = false): array
    {
        return [
            'sectionCounts' => $rustSidebar['section_counts'] ?? $this->sectionCounts(),
            'popularPosts' => $rustSidebar === null ? $this->popularPosts($homeFeed) : $this->hydratePosts($rustSidebar['popular']),
            'documentPosts' => $rustSidebar === null ? $this->documentPosts($homeFeed) : $this->hydratePosts($rustSidebar['documents']),
        ];
    }

    private function hydratePost(array $attributes): PortalApcaPost
    {
        if (is_array($attributes['photos'] ?? null)) {
            $attributes['photos'] = json_encode($attributes['photos'], JSON_THROW_ON_ERROR);
        }

        return (new PortalApcaPost)->newFromBuilder($attributes);
    }

    private function hydratePosts(array $posts): Collection
    {
        return collect(array_map($this->hydratePost(...), $posts));
    }

    /**
     * @return array<string, int>
     */
    private function sectionCounts(): array
    {
        return PortalApcaPost::published()
            ->selectRaw('section, COUNT(*) as total')
            ->groupBy('section')
            ->pluck('total', 'section')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    private function popularPosts(bool $homeFeed)
    {
        return PortalApcaPost::published()
            ->when($homeFeed, fn ($query) => $query->withoutWorkInstructions())
            ->orderByDesc('views_count')
            ->orderByDesc('published_at')
            ->limit(5)
            ->get();
    }

    private function documentPosts(bool $homeFeed)
    {
        return PortalApcaPost::published()
            ->when($homeFeed, fn ($query) => $query->withoutWorkInstructions())
            ->whereNotNull('attachment_path')
            ->orderByDesc('published_at')
            ->limit(5)
            ->get();
    }
}
