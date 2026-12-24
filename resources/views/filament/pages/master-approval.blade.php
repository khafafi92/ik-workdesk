<x-filament-panels::page>
    <div class="scm-workspace" x-on:scm-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus())">
        @if($errors->any())
            <div class="scm-error" role="alert">
                <h2>{{ __('Periksa data berikut') }}</h2>
                <ul>@foreach($errors->all() as $error)<li>{{ __($error) }}</li>@endforeach</ul>
            </div>
        @endif
        @include('filament.pages.scm.partials.approval-settings')
    </div>
</x-filament-panels::page>
