@extends('portal-apca.layout')

@section('title', $activeSection ? ($sections[$activeSection] ?? 'Portal APCA') : 'Portal APCA')

@section('content')
    @php
        $isHome = $activeSection === null && $search === '' && empty($onlyDocuments) && $posts->currentPage() === 1;
        $collection = $posts->getCollection();
        $leadPost = $isHome ? $collection->first() : null;
        $highlightPosts = $isHome ? $collection->slice(1, 3) : collect();
        $feedPosts = $isHome ? $collection->slice(4) : $collection;
    @endphp

    @if($isHome && $leadPost)
        <section class="pa-newsroom-top" aria-labelledby="pa-lead-label">
            <div class="pa-block-header">
                <p id="pa-lead-label" class="pa-edition-label">Berita Utama</p>
            </div>
            <article class="pa-headline">
                <div class="pa-headline-body">
                    <div class="pa-card-meta">
                        <a class="pa-badge" href="{{ route('portal-apca.section', $leadPost->section) }}">{{ $leadPost->sectionLabel() }}</a>
                        @if($leadPost->subSectionLabel())
                            <a class="pa-badge" href="{{ route('portal-apca.section', ['section' => $leadPost->section, 'sub' => $leadPost->sub_section]) }}">{{ $leadPost->subSectionLabel() }}</a>
                        @endif
                        @if($leadPost->is_pinned)
                            <span class="pa-badge pa-badge--pinned">Disematkan</span>
                        @endif
                    </div>
                    <h1 class="pa-headline-title">
                        <a @include('portal-apca.post-link', ['entry' => $leadPost])>{{ $leadPost->title }}</a>
                    </h1>
                    <p class="pa-headline-summary">
                        {{ $leadPost->summary ?: \Illuminate\Support\Str::limit(strip_tags($leadPost->content), 220) }}
                    </p>
                    <div class="pa-card-meta">
                        <span>{{ ($leadPost->published_at ?? $leadPost->created_at)?->format('d M Y') }}</span>
                        <span>{{ $leadPost->views_count }} kali dibaca</span>
                    </div>
                    <div class="pa-headline-footer">
                        <a class="pa-readmore" @include('portal-apca.post-link', ['entry' => $leadPost])>{{ $leadPost->externalDestination() ? 'Buka tab baru' : 'Baca artikel' }} <span aria-hidden="true">&rarr;</span></a>
                        @if($leadPost->attachment_path && ! $leadPost->isImageAttachment())
                            <a class="pa-attachment-chip" href="{{ route('portal-apca.attachment', $leadPost) }}">
                                Lampiran: {{ $leadPost->attachment_name ?: 'Unduh Dokumen' }}
                            </a>
                        @endif
                    </div>
                </div>
                <a class="pa-headline-media" @include('portal-apca.post-link', ['entry' => $leadPost]) aria-label="{{ $leadPost->title }}">
                    <img src="{{ $leadPost->thumbnailUrl() }}" alt="" fetchpriority="high">
                </a>
            </article>
        </section>

        @if($highlightPosts->isNotEmpty())
            <section class="pa-news-block" aria-labelledby="pa-highlights">
                <div class="pa-block-header">
                    <h2 id="pa-highlights" class="pa-section-heading">Sorotan</h2>
                </div>
                <div class="pa-highlights-grid">
                    @foreach($highlightPosts as $highlight)
                        <article class="pa-highlight-card">
                            <a class="pa-highlight-thumb" @include('portal-apca.post-link', ['entry' => $highlight]) aria-label="{{ $highlight->title }}">
                                <img src="{{ $highlight->thumbnailUrl() }}" alt="" loading="lazy" decoding="async">
                            </a>
                            <div class="pa-card-meta">
                                <a class="pa-badge" href="{{ route('portal-apca.section', $highlight->section) }}">{{ $highlight->sectionLabel() }}</a>
                                <span>{{ ($highlight->published_at ?? $highlight->created_at)?->format('d M Y') }}</span>
                            </div>
                            <h3 class="pa-highlight-title">
                                <a @include('portal-apca.post-link', ['entry' => $highlight])>{{ $highlight->title }}</a>
                            </h3>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
    @endif

    @if(! $isHome || $feedPosts->isNotEmpty())
        @php($headingTag = $leadPost ? 'h2' : 'h1')
        <section class="pa-news-block" aria-labelledby="pa-feed-heading">
            <div class="pa-block-header">
                <{{ $headingTag }} id="pa-feed-heading" class="pa-section-heading">
                    @if(! empty($onlyDocuments))
                        Dokumen &amp; Lampiran
                    @elseif($galleryHeading)
                        {{ $galleryHeading }}
                    @elseif($schedule)
                        Jadwal Pemeriksaan Kesehatan
                    @elseif($activeSection === 'qms' && $activeSubSection)
                        {{ \Illuminate\Support\Str::after($subSections[$activeSubSection], ' · ') }}
                    @elseif($activeSection && ! empty($activeSubSection))
                        {{ $sections[$activeSection] ?? '' }} · {{ $subSections[$activeSubSection] ?? $activeSubSection }}
                    @elseif($activeSection)
                        {{ $sections[$activeSection] ?? 'Informasi' }}
                    @else
                        Berita &amp; Informasi Terbaru
                    @endif
                </{{ $headingTag }}>
                @if($search !== '')
                    <span class="pa-block-meta">Hasil untuk "{{ $search }}"</span>
                @endif
            </div>

            @if($galleryBack)
                <a class="pa-gallery-link pa-gallery-back" href="{{ $galleryBack['url'] }}">Kembali ke {{ $galleryBack['title'] }}</a>
            @endif

            @if($galleryGroups !== null)
                @include('portal-apca.gallery-overview')
            @elseif($galleryHeading && $feedPosts->isNotEmpty())
                @include('portal-apca.gallery-albums', ['albums' => $feedPosts])
            @elseif($activeSection === 'qms')
                @include('portal-apca.qms', ['documents' => $feedPosts])
            @elseif($schedule && $feedPosts->isNotEmpty())
                <div class="pa-agenda">
                    @foreach($feedPosts as $event)
                        <article class="pa-agenda-event">
                            @if($event->event_start_date)
                                <div class="pa-event-day" aria-hidden="true">
                                    <strong>{{ $event->event_start_date->format('d') }}</strong>
                                    <span>{{ $event->event_start_date->copy()->locale('id')->translatedFormat('M Y') }}</span>
                                </div>
                            @endif
                            <div class="pa-agenda-body">
                                <h2 class="pa-card-title"><a href="{{ route('portal-apca.show', $event) }}">{{ $event->title }}</a></h2>
                                @include('portal-apca.event-details', ['event' => $event])
                                @if($event->summary)
                                    <p class="pa-card-summary">{{ $event->summary }}</p>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="pa-news-list">
                    @forelse($feedPosts as $post)
                        @if($post->externalDestination())
                            <a class="pa-news-row pa-news-row--link" @include('portal-apca.post-link', ['entry' => $post]) aria-labelledby="pa-tool-{{ $post->id }}" aria-describedby="pa-tool-action-{{ $post->id }}">
                                <span class="pa-news-thumb"><img src="{{ $post->coverUrl() }}" alt="" loading="lazy" decoding="async"></span>
                                <div class="pa-news-body">
                                    <div class="pa-card-meta">{{ $post->sectionLabel() }}</div>
                                    <h3 class="pa-card-title" id="pa-tool-{{ $post->id }}">{{ $post->title }}</h3>
                                    <p class="pa-card-summary" id="pa-tool-action-{{ $post->id }}">Buka tab baru</p>
                                </div>
                            </a>
                            @continue
                        @endif
                        @php($video = $post->externalVideo())
                        <article class="pa-news-row">
                            <a class="pa-news-thumb" href="{{ route('portal-apca.show', $post) }}" aria-label="{{ $post->title }}">
                                <img src="{{ $video['thumbnail'] ?? $post->coverUrl() }}" @if($video['thumbnail']) data-pa-cover="{{ $post->coverUrl() }}" @endif alt="" loading="lazy" decoding="async">
                                @if($video['embed'] || $post->isVideoAttachment())
                                    <span class="pa-video-badge">Video</span>
                                @endif
                            </a>
                            <div class="pa-news-body">
                                <div class="pa-card-meta">
                                    <a class="pa-badge" href="{{ route('portal-apca.section', $post->section) }}">{{ $post->sectionLabel() }}</a>
                                    @if($post->subSectionLabel())
                                        <a class="pa-badge" href="{{ route('portal-apca.section', ['section' => $post->section, 'sub' => $post->sub_section]) }}">{{ $post->subSectionLabel() }}</a>
                                    @endif
                                    @if($post->is_pinned)
                                        <span class="pa-badge pa-badge--pinned">Disematkan</span>
                                    @endif
                                    <span>{{ ($post->published_at ?? $post->created_at)?->format('d M Y') }}</span>
                                    <span>{{ $post->views_count }} kali dibaca</span>
                                    @if($post->attachment_path)
                                        <span>{{ $post->isVideoAttachment() ? 'Video tersedia' : 'Lampiran tersedia' }}</span>
                                    @endif
                                </div>
                                <h3 class="pa-card-title">
                                    <a href="{{ route('portal-apca.show', $post) }}">{{ $post->title }}</a>
                                </h3>
                                @if($post->summary || $video['content'] !== '')<p class="pa-card-summary">
                                    {{ $post->summary ?: \Illuminate\Support\Str::limit(strip_tags($video['content']), 170) }}
                                </p>@endif
                                @if($video['url'])
                                    <a class="pa-readmore" href="{{ $video['embed'] ? route('portal-apca.show', $post).'#video' : $video['url'] }}" aria-label="Tonton video {{ $post->title }}">Tonton video</a>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="pa-empty">
                            <p>
                                @if($search !== '')
                                    Tidak ada hasil untuk "{{ $search }}". Coba kata kunci lain.
                                @elseif($onlyDocuments)
                                    Belum ada artikel dengan lampiran di halaman ini.
                                @elseif($activeSection)
                                    Belum ada informasi pada bagian {{ $sections[$activeSection] ?? $activeSection }}.
                                @else
                                    Belum ada informasi yang dipublikasikan di Portal APCA.
                                @endif
                            </p>
                            @if($canManage)
                                <a class="pa-btn" href="{{ url('/panel/portal-apca-manage') }}">Kelola Konten</a>
                            @endif
                        </div>
                    @endforelse
                </div>
            @endif

            @if($galleryGroups === null && $posts->hasPages())
                {{ $posts->onEachSide(1)->links('portal-apca.pagination') }}
            @endif
        </section>
    @elseif($posts->isEmpty())
        <div class="pa-empty">
            <h1 class="pa-section-heading">Berita &amp; Informasi</h1>
            <p>Belum ada informasi yang dipublikasikan di Portal APCA.</p>
            @if($canManage)
                <a class="pa-btn" href="{{ url('/panel/portal-apca-manage') }}">Tambah Konten Pertama</a>
            @endif
        </div>
    @endif

@endsection
