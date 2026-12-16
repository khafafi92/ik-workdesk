@if(isset($photo['video']))
    @php
        $video = $photo['video'];
        $articleUrl = route('portal-apca.show', $album);
        $watchUrl = $video['embed'] ? $articleUrl.'#'.$photo['anchor'] : $video['url'];
    @endphp
    <a class="pa-gallery-media" href="{{ empty($openMedia) ? $articleUrl : $watchUrl }}" aria-label="Tonton video{{ $photo['anchor'] === 'video-2' ? ' 2' : '' }} {{ $album->title }}">
        <img src="{{ $video['thumbnail'] ?? $album->coverUrl() }}" @if($video['thumbnail']) data-pa-cover="{{ $album->coverUrl() }}" @endif alt="" loading="lazy" decoding="async">
        <span class="pa-video-badge">Video</span>
    </a>
@else
@php
    $mediaUrl = $photo ? $album->photoUrl($photo) : route('portal-apca.attachment', ['post' => $album, 'inline' => 1]);
    $video = ! $photo && $album->isVideoAttachment();
@endphp

@if(! empty($openMedia) && $video)
    <div class="pa-gallery-media">
        <video controls playsinline preload="metadata" src="{{ $mediaUrl }}" aria-label="Video {{ $album->title }}"></video>
    </div>
@else
    <a class="pa-gallery-media" href="{{ ! empty($openMedia) ? $mediaUrl : route('portal-apca.show', $album) }}"
        aria-label="{{ $photo ? $album->title.' · '.$photo['name'] : $album->title }}">
        @if($video)
            <video muted playsinline preload="metadata" src="{{ $mediaUrl }}"></video>
            <span class="pa-video-badge">Video</span>
        @else
            <img src="{{ $mediaUrl }}" alt="" loading="lazy" decoding="async">
        @endif
    </a>
@endif
@endif
