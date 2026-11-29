@props(['status'])

@php
    $tone = match ($status) {
        'approval', 'submitted' => 'waiting',
        'sourcing', 'quotations', 'evaluation', 'legal' => 'active',
        'selected' => 'discussion',
        'completed' => 'done',
        default => 'neutral',
    };
@endphp

<td {{ $attributes->class('ik-list-state') }} data-state="{{ $tone }}">
    {{ $slot }}
</td>
