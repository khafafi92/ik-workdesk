@if($event->isHseSchedule() && $event->event_start_date)
    @php
        $start = $event->event_start_date->copy()->locale('id');
        $end = $event->event_end_date?->copy()->locale('id');
    @endphp
    <dl class="pa-event-details">
        <div>
            <dt>Hari / tanggal</dt>
            <dd>
                <time datetime="{{ $start->toDateString() }}">{{ $start->translatedFormat('l, j F Y') }}</time>
                @if($end && ! $start->isSameDay($end))
                    sampai <time datetime="{{ $end->toDateString() }}">{{ $end->translatedFormat('l, j F Y') }}</time>
                @endif
            </dd>
        </div>
        <div><dt>Waktu</dt><dd>{{ substr($event->event_start_time, 0, 5) }}–{{ substr($event->event_end_time, 0, 5) }} WIB</dd></div>
        <div><dt>Lokasi</dt><dd>{{ $event->event_location }}</dd></div>
    </dl>
@endif
