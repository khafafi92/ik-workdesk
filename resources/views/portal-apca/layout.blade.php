<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Portal APCA') | {{ config('app.name', 'IK WorkDesk') }}</title>
    <x-workspace-styles />
    <link rel="stylesheet" href="{{ asset('css/portal-apca.css') }}?v={{ filemtime(public_path('css/portal-apca.css')) }}">
    <script src="{{ asset('js/portal-apca.js') }}?v={{ filemtime(public_path('js/portal-apca.js')) }}" defer></script>
</head>
<body class="pa-body">
    <a class="pa-skip" href="#pa-content">Lewati ke konten utama</a>

    <div class="pa-ecosystem-bar">
        <div class="pa-container pa-ecosystem-inner">
            <span>Ekosistem Internal 9</span>
            <div class="pa-ecosystem-actions">
                <a class="pa-ecosystem-link" href="https://www.kpmog.com" target="_blank" rel="noopener noreferrer">KPMOG</a>
                <a class="pa-ecosystem-link" href="https://www.apcaengineering.com" target="_blank" rel="noopener noreferrer">APCA Engineering</a>
                @auth
                    <span>{{ auth()->user()->name }}</span>
                @endauth
            </div>
        </div>
    </div>

    <header class="pa-header">
        <div class="pa-container">
            <div class="pa-header-top">
                <a class="pa-brand" href="{{ route('portal-apca.index') }}">
                    <img src="{{ asset('img/brands/apca.png') }}" alt="" width="350" height="259">
                    <span>Portal APCA</span>
                </a>

                <div class="pa-header-cta">
                    @auth
                        @if(! empty($canManage))
                            <a class="pa-btn pa-btn--secondary" href="{{ url('/panel/portal-apca-manage') }}">Kelola Konten</a>
                        @endif
                        <a class="pa-btn" href="{{ url('/panel') }}">Panel WorkDesk</a>
                    @else
                        <a class="pa-btn" href="{{ route('login') }}">Masuk WorkDesk</a>
                    @endauth
                </div>

                <form class="pa-header-search" role="search" method="GET" action="{{ $activeSection ? route('portal-apca.section', $activeSection) : route('portal-apca.index') }}">
                    @if(request()->routeIs('portal-apca.section') && $activeSubSection)
                        <input type="hidden" name="sub" value="{{ $activeSubSection }}">
                    @endif
                    @if(! empty($generalGallery))
                        <input type="hidden" name="umum" value="1">
                    @endif
                    @if(! empty($onlyDocuments))
                        <input type="hidden" name="dokumen" value="1">
                    @endif
                    <input type="search" name="q" value="{{ $search ?? '' }}" placeholder="{{ $activeSection ? 'Cari di '.$sections[$activeSection] : 'Cari berita atau dokumen' }}" aria-label="{{ $activeSection ? 'Cari di '.$sections[$activeSection] : 'Cari di Portal APCA' }}">
                    <button class="pa-btn" type="submit">Cari</button>
                    <span class="pa-search-status" role="status"></span>
                </form>
            </div>

            <div class="pa-nav-strip">
                <button type="button" class="pa-nav-toggle" aria-controls="pa-nav" hidden>Kanal Portal</button>
                <nav class="pa-nav" id="pa-nav" aria-label="Navigasi Portal APCA">
                    <a href="{{ route('portal-apca.index') }}" @if($activeSection === null && request()->routeIs('portal-apca.index')) aria-current="page" @endif>Beranda</a>
                    @foreach($sections as $key => $label)
                        @php($groups = ($menuGroups ?? [])[$key] ?? [])
                        <div class="pa-nav-item">
                            <a href="{{ route('portal-apca.section', $key) }}" @if($activeSection === $key) aria-current="{{ request()->routeIs('portal-apca.show') || ! empty($activeSubSection) ? 'location' : 'page' }}" @endif>
                                {{ $label }}
                            </a>
                            @if($groups)
                                <details class="pa-nav-details" name="pa-kanal">
                                    <summary aria-label="Subkanal {{ $label }}"></summary>
                                    <div class="pa-dropdown {{ $key === 'qms' ? 'pa-dropdown--wide' : '' }}">
                                        @foreach($groups as $entry)
                                            @if(isset($entry['items']))
                                                <div>
                                                    <div class="pa-dropdown-heading">{{ $entry['label'] }}</div>
                                                    @foreach($entry['items'] as $subItem)
                                                        <a href="{{ route('portal-apca.section', ['section' => $key, 'sub' => $subItem['sub']]) }}" @if(($activeSubSection ?? null) === $subItem['sub']) aria-current="{{ request()->routeIs('portal-apca.show') ? 'location' : 'page' }}" @endif>{{ $subItem['label'] }}</a>
                                                    @endforeach
                                                </div>
                                            @else
                                                <a href="{{ route('portal-apca.section', ['section' => $key, 'sub' => $entry['sub']]) }}"
                                                    @if(($activeSubSection ?? null) === $entry['sub'])
                                                        aria-current="{{ request()->routeIs('portal-apca.show') || ! empty($generalGallery) ? 'location' : 'page' }}"
                                                    @elseif($entry['sub'] === 'gallery_hse' && str_starts_with((string) $activeSubSection, 'gallery_hse_'))
                                                        aria-current="location"
                                                    @endif>{{ $entry['label'] }}</a>
                                            @endif
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                        </div>
                    @endforeach
                </nav>
            </div>
        </div>
    </header>

    <div class="pa-container pa-main">
        <main id="pa-content" tabindex="-1">
            @yield('content')
        </main>

        <aside class="pa-sidebar" aria-label="Informasi dan tautan">
            @if(! empty($popularPosts) && $popularPosts->isNotEmpty())
                <section>
                    <h2 class="pa-side-title">Konten Populer</h2>
                    <ol class="pa-side-list">
                        @foreach($popularPosts as $popular)
                            <li>
                                <a class="pa-popular-item" href="{{ route('portal-apca.show', $popular) }}">
                                    <span class="pa-popular-rank" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <span>
                                        <span>{{ $popular->title }}</span>
                                        <small>{{ $popular->sectionLabel() }} · {{ $popular->views_count }} kali dibaca</small>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            @if(! empty($documentPosts) && $documentPosts->isNotEmpty())
                <section>
                    <h2 class="pa-side-title">Dokumen &amp; Pedoman Terbaru</h2>
                    <ul class="pa-side-list">
                        @foreach($documentPosts as $docPost)
                            <li>
                                <a href="{{ route('portal-apca.attachment', $docPost) }}">
                                    <span>{{ $docPost->attachment_name ?: $docPost->title }}</span>
                                    <small>{{ $docPost->sectionLabel() }} · Unduh lampiran</small>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section>
                <h2 class="pa-side-title">Layanan Cepat WorkDesk</h2>
                <div class="pa-quick-apps">
                    <a href="{{ route('filament.admin.pages.scm.pengadaan') }}">PR / SR <small>Pengadaan</small></a>
                    <a href="{{ route('filament.admin.pages.perjalanan-dinas.spd') }}">SPD &amp; LPJ <small>Perjalanan dinas</small></a>
                    <a href="{{ route('filament.admin.pages.meeting-room-calendar') }}">Meeting Room <small>Jadwal ruangan</small></a>
                    <a href="{{ route('filament.admin.pages.vehicle-booking-calendar') }}">Kendaraan <small>Booking operasional</small></a>
                    <a href="{{ route('filament.admin.resources.service-desk.index') }}">Service Desk <small>Tiket &amp; bantuan IT</small></a>
                    <a href="{{ route('filament.admin.pages.live-attendance-page') }}">Absensi &amp; Cuti <small>Kehadiran karyawan</small></a>
                </div>
            </section>

            <section>
                <h2 class="pa-side-title">Ruang Informasi</h2>
                <ul class="pa-section-links">
                    @foreach($sections as $key => $label)
                        <li>
                            <a href="{{ route('portal-apca.section', $key) }}">
                                <span>{{ $label }}</span>
                                <span>{{ $sectionCounts[$key] ?? 0 }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </div>

    <footer class="pa-footer">
        <div class="pa-container pa-footer-inner">
            <p>&copy; {{ date('Y') }} Portal APCA · IK WorkDesk</p>
            <nav class="pa-social-list" aria-label="Media sosial APCA dan KPMOG">
                <a href="https://www.instagram.com/apcatirtaengineering" target="_blank" rel="noopener noreferrer">Instagram APCA</a>
                <a href="https://id.linkedin.com/company/apca-tirta-engineering" target="_blank" rel="noopener noreferrer">LinkedIn APCA</a>
                <a href="https://www.instagram.com/kpmoilandgas/" target="_blank" rel="noopener noreferrer">Instagram KPMOG</a>
                <a href="https://id.linkedin.com/company/kpmog" target="_blank" rel="noopener noreferrer">LinkedIn KPMOG</a>
            </nav>
        </div>
    </footer>
</body>
</html>
