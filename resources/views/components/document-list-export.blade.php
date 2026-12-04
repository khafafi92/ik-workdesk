@props(['total', 'canExport'])

<div class="scm-field">
    <label for="document-month">{{ __('Document month') }}</label>
    <x-filament::input.wrapper :valid="! $errors->has('documentMonth')">
        <x-filament::input id="document-month" type="month" wire:model.live="documentMonth" aria-describedby="document-list-total" />
    </x-filament::input.wrapper>
    @error('documentMonth') <p role="alert">{{ $message }}</p> @enderror
</div>
<div class="flex flex-wrap items-center gap-3">
    <span id="document-list-total" role="status">{{ __('Total documents: :count', ['count' => $total]) }}</span>
    @if($canExport)
        <x-filament::button color="gray" wire:click="exportExcel" wire:loading.attr="disabled" wire:target="documentMonth,exportExcel">
            {{ __('Export Excel') }}
        </x-filament::button>
    @endif
</div>
