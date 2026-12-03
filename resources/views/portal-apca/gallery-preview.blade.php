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
