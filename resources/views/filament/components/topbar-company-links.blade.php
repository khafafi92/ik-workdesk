@php
    $links = [
        ...(\App\Filament\Pages\AiAssistantChat::canAccess()
            ? [['label' => __('Ask Me'), 'url' => \App\Filament\Pages\AiAssistantChat::getUrl(), 'external' => false]]
            : []),
        ['label' => 'Portal Apca Group', 'url' => route('portal-apca.index'), 'external' => false],
        ['label' => __('Web APCA'), 'url' => 'https://www.apcaengineering.com', 'external' => true],
        ['label' => __('Web KPMOG'), 'url' => 'https://www.kpmog.com', 'external' => true],
    ];
@endphp

<div class="ik-topbar-company-links" role="group" aria-label="{{ __('Tautan perusahaan') }}">
    <div class="ik-topbar-company-links-list">
        @foreach ($links as $link)
            <a href="{{ $link['url'] }}"
                @if ($link['external']) target="_blank" rel="noopener noreferrer" @endif
            >{{ $link['label'] }}</a>
        @endforeach
    </div>

    <x-filament::dropdown class="ik-topbar-company-dropdown" placement="bottom-start" :shift="true">
        <x-slot name="trigger">
            <button type="button" class="ik-topbar-company-toggle" aria-label="{{ __('Tautan perusahaan') }}">
                {{ __('Tautan') }}
                <x-filament::icon icon="heroicon-m-chevron-down" aria-hidden="true" />
            </button>
        </x-slot>

        <x-filament::dropdown.list>
            @foreach ($links as $link)
                <x-filament::dropdown.list.item
                    tag="a"
                    :href="$link['url']"
                    :spa-mode="false"
                    :target="$link['external'] ? '_blank' : null"
                    :rel="$link['external'] ? 'noopener noreferrer' : null"
                    class="ik-topbar-company-dropdown-link"
                >{{ $link['label'] }}</x-filament::dropdown.list.item>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
</div>
