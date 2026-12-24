<x-filament-panels::page>
    @vite('resources/css/scm.css')
    <link rel="stylesheet" href="{{ asset('css/portal-apca-admin.css') }}?v={{ filemtime(public_path('css/portal-apca-admin.css')) }}">
    <div class="scm-workspace">
        @if($errors->any())
            <div class="scm-error" role="alert">
                <h2>Periksa isian konten</h2>
                <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if($missing)
            <section class="scm-panel"><p role="alert">Tabel Portal Apca Group belum tersedia. Jalankan migrasi terlebih dahulu.</p></section>
        @else
            @include('filament.pages.partials.portal-apca-editor')

            <section class="scm-panel ik-list-section">
                <header class="scm-heading">
                    <div>
                        <h2>Daftar Konten</h2>
                    </div>
                    <div class="scm-actions">
                        <a href="{{ route('portal-apca.index') }}" target="_blank" rel="noopener">Buka Portal Apca Group</a>
                        <x-filament::button type="button" wire:click="newPost">Tambah Konten</x-filament::button>
                    </div>
                </header>

                <div class="scm-grid ik-list-toolbar">
                    <x-scm.select model="sectionFilter" label="Bagian" :options="$sections" placeholder="Semua bagian" :live="true" />
                    @if(! empty($filterSubSections))
                        <x-scm.select model="subSectionFilter" label="Sub-bagian" :options="$filterSubSections" placeholder="Semua sub-bagian" :live="true" />
                    @endif
                    <x-scm.field model="search" type="search" label="Cari judul atau ringkasan" :live="true" />
                </div>

                <div class="scm-scroll ik-list-table" role="region" aria-label="Daftar konten Portal Apca Group" tabindex="0">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Bagian</th>
                                <th scope="col">Judul</th>
                                <th scope="col">Status</th>
                                <th scope="col">Dibaca</th>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($posts as $row)
                                <tr wire:key="portal-post-{{ $row->id }}">
                                    <td>
                                        {{ $row->sectionLabel() }}
                                        @if($row->subSectionLabel())
                                            <br><small>{{ $row->subSectionLabel() }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        <strong>{{ $row->title }}</strong>
                                        @if($row->is_pinned)<span> · Disematkan</span>@endif
                                        @if($row->attachment_path)<span> · Lampiran</span>@endif
                                        @if($row->photos)<span> · {{ count($row->photos) }} foto</span>@endif
                                    </td>
                                    <td class="ik-list-state" data-state="{{ $row->is_published ? 'done' : 'neutral' }}">
                                        {{ $row->is_published ? 'Terbit' : 'Draft' }}
                                    </td>
                                    <td>{{ $row->views_count }}x</td>
                                    <td>{{ ($row->published_at ?? $row->created_at)?->format('d/m/Y') }}</td>
                                    <td>
                                        <div class="scm-actions">
                                            <a href="{{ route('portal-apca.show', $row) }}" target="_blank" rel="noopener">Lihat</a>
                                            <button type="button" wire:click="togglePublish({{ $row->id }})">{{ $row->is_published ? 'Jadikan Draft' : 'Terbitkan' }}</button>
                                            <button type="button" wire:click="editPost({{ $row->id }})">Ubah</button>
                                            <button type="button" wire:click="deletePost({{ $row->id }})" wire:confirm="Hapus konten ini dari Portal Apca Group?">Hapus</button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6">Belum ada konten yang cocok dengan filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $posts->links() }}
            </section>

        @endif
    </div>
</x-filament-panels::page>
