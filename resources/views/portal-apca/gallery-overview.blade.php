<div class="pa-gallery-sections">
    @foreach($galleryGroups as $category => $group)
        <section class="pa-gallery-section" aria-labelledby="pa-{{ $category }}">
            <div class="pa-gallery-heading">
                <h2 id="pa-{{ $category }}" class="pa-section-heading">{{ $group['label'] }}</h2>
                @if($group['albums']->isNotEmpty())
                    <a class="pa-gallery-link"
                        href="{{ route('portal-apca.section', ['section' => $activeSection, 'sub' => $category] + ($category === 'gallery_hse' ? ['umum' => 1] : [])) }}"
                        aria-label="Lihat semua dokumentasi {{ $group['label'] }}">Lihat semua</a>
                @endif
            </div>
            @if($group['media']->isNotEmpty())
                <div class="pa-gallery-preview">
                    @foreach($group['media'] as $item)
                        @include('portal-apca.gallery-preview', $item)
                    @endforeach
                </div>
            @elseif($group['albums']->isNotEmpty())
                <ul class="pa-side-list">
                    @foreach($group['albums'] as $album)
                        <li><a href="{{ route('portal-apca.show', $album) }}">{{ $album->title }}</a></li>
                    @endforeach
                </ul>
            @else
                <p class="pa-card-summary">Belum ada dokumentasi yang dipublikasikan.</p>
            @endif
        </section>
    @endforeach
</div>
