@php($destination = $entry->externalDestination())
href="{{ $destination ?? route('portal-apca.show', $entry) }}"{!! $destination ? ' target="_blank" rel="noopener noreferrer"' : '' !!}
