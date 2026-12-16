@extends('portal-apca.layout')

@section('title', $post->title)

@section('content')
    @php
        $content = $post->externalVideo()['content'];
        $videos = $post->externalVideos();
    @endphp
    <article class="pa-article">
        <div class="pa-card-meta">
            <a class="pa-badge" href="{{ route('portal-apca.section', $post->section) }}">{{ $post->sectionLabel() }}</a>
            @if($post->subSectionLabel())
                <a class="pa-badge" href="{{ route('portal-apca.section', ['section' => $post->section, 'sub' => $post->sub_section]) }}">{{ $post->subSectionLabel() }}</a>
            @endif
            @if($post->is_pinned)
                <span class="pa-badge pa-badge--pinned">Disematkan</span>
            @endif
            @if(! $post->is_published)
                <span class="pa-badge pa-badge--pinned">Draf</span>
            @endif
        </div>

        <h1>{{ $post->title }}</h1>

        @if($post->summary)
            <p class="pa-article-summary">{{ $post->summary }}</p>
        @endif

        <div class="pa-card-meta pa-article-byline">
            @if($post->author)
                <span>Oleh {{ $post->author->name }}</span>
            @endif
            <span>{{ ($post->published_at ?? $post->created_at)?->format('d M Y H:i') }}</span>
            <span>{{ $post->views_count }} kali dibaca</span>
        </div>

        @include('portal-apca.event-details', ['event' => $post])

        @foreach($videos as $anchor => $video)
            @continue(! $video['embed'])
            <div class="pa-video-player" id="{{ $anchor }}">
                <a class="pa-video-poster" href="{{ $video['url'] }}" data-pa-video-embed="{{ $video['embed'] }}" aria-label="Putar video {{ count($videos) > 1 ? $loop->iteration.' ' : '' }}{{ $post->title }}">
                    <img src="{{ $video['thumbnail'] }}" data-pa-cover="{{ $post->coverUrl() }}" alt="" decoding="async">
                    <span>Putar video{{ count($videos) > 1 ? ' '.$loop->iteration : '' }}</span>
                </a>
            </div>
        @endforeach

        @if($post->photos)
            <ul class="pa-article-photos" aria-label="Foto {{ $post->title }}">
                @foreach($post->photos as $photo)
                    <li>
                        <a href="{{ $post->photoUrl($photo) }}" aria-label="Buka foto {{ $photo['name'] }}">
                            <img src="{{ $post->photoUrl($photo) }}" alt="" loading="{{ $loop->first ? 'eager' : 'lazy' }}" decoding="async">
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if($post->isImageAttachment())
            <figure class="pa-article-figure">
                <img src="{{ route('portal-apca.attachment', ['post' => $post, 'inline' => 1]) }}" alt="{{ $post->title }}">
            </figure>
        @elseif($post->isVideoAttachment())
            <figure class="pa-article-figure">
                <video controls preload="metadata" src="{{ route('portal-apca.attachment', ['post' => $post, 'inline' => 1]) }}"></video>
            </figure>
        @endif

        @if($content !== '')
            <div class="pa-article-body">{{ $content }}</div>
        @endif

        @if($post->isPdfAttachment())
            <div class="pa-pdf-viewer">
                <iframe src="{{ route('portal-apca.attachment', ['post' => $post, 'inline' => 1]) }}" title="{{ $post->attachment_name ?: $post->title }}" loading="lazy"></iframe>
            </div>
        @endif

        <div class="pa-article-actions">
            @foreach($videos as $video)
                <a class="pa-btn" href="{{ $video['url'] }}">{{ count($videos) > 1 ? 'Video '.$loop->iteration.' · ' : '' }}{{ $video['provider'] ? 'Buka di '.$video['provider'] : 'Tonton video' }}</a>
            @endforeach
            @if($post->attachment_path)
                <a class="pa-btn" href="{{ route('portal-apca.attachment', $post) }}">
                    Unduh Lampiran{{ $post->attachment_name ? ' ('.$post->attachment_name.')' : '' }}
                </a>
            @endif

            <a class="pa-btn pa-btn--secondary" href="{{ route('portal-apca.section', array_filter(['section' => $post->section, 'sub' => $post->sub_section])) }}">
                <span aria-hidden="true">&larr;</span> Kembali ke {{ $post->subSectionLabel() ?? $post->sectionLabel() }}
            </a>
        </div>
    </article>

    @if($related->isNotEmpty())
        <section class="pa-news-block" aria-labelledby="pa-related">
            <div class="pa-block-header">
                <h2 id="pa-related" class="pa-section-heading">Informasi Terkait</h2>
            </div>
            <ul class="pa-side-list pa-related-list">
                @foreach($related as $item)
                    <li>
                        <a @include('portal-apca.post-link', ['entry' => $item])>
                            <span>{{ $item->title }}</span>
                            <small>{{ ($item->published_at ?? $item->created_at)?->format('d M Y') }}</small>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
