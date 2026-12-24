@props(['model', 'options', 'selected', 'locked' => false, 'live' => false])
@php($fieldId = 'scm-'.str_replace('.', '-', $model))
<div class="scm-field">
    <label for="{{ $fieldId }}">{{ __('Nama pemohon') }}</label>
    <select id="{{ $fieldId }}" @if($live) wire:model.live="{{ $model }}" @else wire:model="{{ $model }}" @endif
        aria-describedby="{{ $fieldId }}-help" @disabled($locked) required>
        @if(!isset($options[$selected]))
            <option value="{{ $selected }}" disabled>{{ __('Akun tidak tersedia') }} #{{ $selected }}</option>
        @endif
        @foreach($options as $id => $name)
            <option value="{{ $id }}">{{ $name }}</option>
        @endforeach
    </select>
    <p class="scm-help" id="{{ $fieldId }}-help">{{ $locked ? __('Gunakan Salin untuk memilih pemohon lain.') : __('Aturan untuk satu nama didahulukan dari aturan Semua pemohon.') }}</p>
</div>
