<div class="pa-gallery-grid">
    @foreach($albums as $album)
        <article class="pa-gallery-card">
            <div class="pa-gallery-body">
                <h2 class="pa-highlight-title"><a href="{{ route('portal-apca.show', $album) }}">{{ $album->title }}</a></h2>
                <div class="pa-card-meta">
                    <span>{{ ($album->published_at ?? $album->created_at)?->format('d M Y') }}</span>
                    @if($album->photos)
                        <span>{{ count($album->photos) }} foto</span>
                    @endif
                </div>
            </div>
            @if($media = $album->galleryMedia())
                <div class="pa-gallery-preview">
                    @foreach($media as $photo)
                        @include('portal-apca.gallery-preview', ['openMedia' => true])
                    @endforeach
                </div>
            @endif
        </article>
    @endforeach
</div>
