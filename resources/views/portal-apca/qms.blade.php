@php
    $qmsTypes = $menuGroups['qms'];
    $companySuffix = str_ends_with((string) $activeSubSection, '_kpmog') ? '_kpmog' : '_apca';
    $activeType = collect($qmsTypes)->first(
        fn (array $type) => in_array($activeSubSection, array_column($type['items'], 'sub'), true),
    );
@endphp

<div class="pa-qms-navigation">
    <nav class="pa-qms-nav" aria-label="Jenis dokumen QMS">
        <a href="{{ route('portal-apca.section', 'qms') }}" @if($activeSubSection === null) aria-current="page" @endif>Semua dokumen</a>
        @foreach($qmsTypes as $type)
            @php
                $target = collect($type['items'])->first(
                    fn (array $item) => str_ends_with($item['sub'], $companySuffix),
                ) ?? $type['items'][0];
            @endphp
            <a href="{{ route('portal-apca.section', ['section' => 'qms', 'sub' => $target['sub']]) }}"
                @if($type === $activeType) aria-current="page" @endif>{{ $type['label'] }}</a>
        @endforeach
    </nav>

    @if($activeType)
        <nav class="pa-qms-companies" aria-labelledby="pa-qms-company-label">
            <span id="pa-qms-company-label">Perusahaan</span>
            @foreach($activeType['items'] as $item)
                <a href="{{ route('portal-apca.section', ['section' => 'qms', 'sub' => $item['sub']]) }}"
                    @if($activeSubSection === $item['sub']) aria-current="page" @endif>
                    {{ str_ends_with($item['sub'], '_kpmog') ? 'KPMOG' : 'APCA' }}
                </a>
            @endforeach
        </nav>
    @endif
</div>

@if($documents->isEmpty())
    <div class="pa-empty">
        <p>{{ $search === '' ? 'Belum ada dokumen dalam kategori ini.' : 'Tidak ada dokumen yang cocok. Coba kata kunci lain.' }}</p>
        @if($canManage)
            <a class="pa-btn" href="{{ route('filament.admin.pages.portal-apca-manage') }}">Kelola Konten</a>
        @endif
    </div>
@else
    @php
        $isInstruction = in_array($activeSubSection, ['instruksi_kerja_apca', 'instruksi_kerja_kpmog'], true);
        $groupLabels = $isInstruction ? ['instructions' => null] : \App\Models\PortalApcaPost::QMS_GROUPS + ['umum' => 'Umum'];
        $byGroup = $isInstruction ? collect(['instructions' => $documents]) : $documents->groupBy(fn ($document) => $document->qms_group ?? 'umum');
    @endphp
    @foreach($groupLabels as $key => $label)
        @if($byGroup->has($key))
            <section class="pa-qms-group" @if($label) aria-labelledby="pa-qms-{{ $key }}" @endif>
                @if($label)<h2 id="pa-qms-{{ $key }}" class="pa-section-heading">{{ $label }}</h2>@endif
                <ul class="pa-side-list pa-qms-list">
                    @foreach($byGroup[$key] as $document)
                        @php
                            $articleUrl = route('portal-apca.show', $document);
                            $documentUrl = $document->attachment_path
                                ? route('portal-apca.attachment', ['post' => $document] + ($document->isPdfAttachment() ? ['inline' => 1] : []))
                                : $articleUrl;
                        @endphp
                        <li>
                            <a href="{{ $documentUrl }}">
                                {{ $document->title }}
                                @if($document->attachment_path || $document->subSectionLabel())
                                    <small>{{ $document->attachment_name ?: $document->subSectionLabel() }}</small>
                                @endif
                            </a>
                            @if($document->attachment_path)
                                <a class="pa-qms-detail" href="{{ $articleUrl }}" aria-label="Detail {{ $document->title }}">Detail</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach
@endif
