<x-filament-panels::page>
    @php
        $calendar = $this->getCalendarData();
    @endphp

    <div class="mr-calendar-page">
        <section class="mr-calendar-hero">
            <div>
                <p class="mr-calendar-eyebrow">{{ __('Meeting Room') }}</p>
                <h1>{{ __('Weekly room schedule') }}</h1>
                <p>
                    {{ __('See the availableness of the entire room and book the schedule without clashing.') }}
                </p>
            </div>

            <div class="mr-calendar-nav">
                <button type="button" wire:click="previousWeek" aria-label="{{ __('Previous week') }}">
                    <x-heroicon-o-chevron-left />
                </button>
                <button type="button" wire:click="currentWeek" class="mr-calendar-today">
                    {{ __('Today') }}
                </button>
                <button type="button" wire:click="nextWeek" aria-label="{{ __('Next week') }}">
                    <x-heroicon-o-chevron-right />
                </button>
            </div>
        </section>

        <div class="mr-calendar-period" aria-live="polite" aria-atomic="true">
            {{ $calendar['start']->translatedFormat('d M') }}
            –
            {{ $calendar['end']->translatedFormat('d M Y') }}
        </div>

        @if ($calendar['rooms']->isEmpty())
            <div class="mr-calendar-empty">
                <x-heroicon-o-building-office-2 />
                <strong>{{ __('No active room yet') }}</strong>
                <p>{{ __('Admins can add or activate spaces via the Meeting Rooms menu.') }}</p>
            </div>
        @else
            <div class="mr-calendar-scroll">
                <div class="mr-calendar-grid">
                    <div class="mr-calendar-corner">{{ __('Room') }}</div>

                    @foreach ($calendar['days'] as $day)
                        <div @class([
                            'mr-calendar-day',
                            'is-today' => $day->isToday(),
                        ])>
                            <span>{{ $day->translatedFormat('D') }}</span>
                            <strong>{{ $day->format('d') }}</strong>
                            <small>{{ $day->translatedFormat('M') }}</small>
                        </div>
                    @endforeach

                    @foreach ($calendar['rooms'] as $room)
                        <div class="mr-calendar-room">
                            <strong>{{ $room->name }}</strong>
                            <span>
                                {{ $room->location ?: __('Location not set') }}
                                · {{ __(':count people', ['count' => $room->capacity]) }}
                            </span>
                            <small>
                                {{ substr($room->available_from, 0, 5) }}
                                –{{ substr($room->available_until, 0, 5) }}
                            </small>
                        </div>

                        @foreach ($calendar['days'] as $day)
                            @php
                                $key = $room->id.'|'.$day->format('Y-m-d');
                                $dayBookings = $calendar['bookings']->get($key, collect());
                            @endphp

                            <div @class([
                                'mr-calendar-cell',
                                'is-today' => $day->isToday(),
                            ])>
                                @forelse ($dayBookings as $booking)
                                    @php
                                        $canView = auth()->user()?->can('view', $booking) === true;
                                        $canEdit = \App\Filament\Resources\MeetingBookings\MeetingBookingResource::canEdit($booking);
                                    @endphp

                                    <a
                                        href="{{ $canEdit
                                            ? \App\Filament\Resources\MeetingBookings\MeetingBookingResource::getUrl('edit', ['record' => $booking])
                                            : \App\Filament\Resources\MeetingBookings\MeetingBookingResource::getUrl('index') }}"
                                        class="mr-calendar-event"
                                        wire:navigate
                                    >
                                        <time>
                                            {{ $booking->start_at->format('H:i') }}
                                            –{{ $booking->end_at->format('H:i') }}
                                        </time>
                                        <strong>{{ $canView ? $booking->title : __('Booked') }}</strong>
                                        <span>{{ $canView ? ($booking->organizer?->name ?? '-') : __('Reserved') }}</span>
                                    </a>
                                @empty
                                    @if ($day->copy()->endOfDay()->isPast())
                                        <span class="mr-calendar-open is-past">
                                            <span>{{ __('Past') }}</span>
                                        </span>
                                    @elseif ($this->canCreateBooking())
                                        <a
                                            href="{{ $this->getBookUrl($room->id, $day->format('Y-m-d')) }}"
                                            class="mr-calendar-open"
                                            wire:navigate
                                        >
                                            <x-heroicon-o-plus />
                                            <span>{{ __('Available') }}</span>
                                        </a>
                                    @else
                                        <span class="mr-calendar-open">
                                            <span>{{ __('Available') }}</span>
                                        </span>
                                    @endif
                                @endforelse
                            </div>
                        @endforeach
                    @endforeach
                </div>
            </div>
        @endif

        <div class="mr-calendar-legend">
            <span><i class="is-booked"></i> {{ __('Booked') }}</span>
            <span><i class="is-open"></i> {{ __('Available') }}</span>
            <span>{{ __('Calendar uses Asia/Jakarta time.') }}</span>
        </div>
    </div>
</x-filament-panels::page>
