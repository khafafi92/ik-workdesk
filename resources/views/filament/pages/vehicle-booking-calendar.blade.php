<x-filament-panels::page>
    @php
        $calendar = $this->getCalendarData();
    @endphp

    <div class="mr-calendar-page">
        <section class="mr-calendar-hero">
            <div>
                <p class="mr-calendar-eyebrow">{{ __('Vehicle Booking') }}</p>
                <h1>{{ __('Weekly vehicle schedule') }}</h1>
                <p>
                    {{ __('See what vehicles are available and plan an unscheduled journey.') }}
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

        @if ($calendar['vehicles']->isEmpty())
            <div class="mr-calendar-empty">
                <x-heroicon-o-truck />
                <strong>{{ __('No active vehicles yet') }}</strong>
                <p>{{ __('Admins or GAs can add vehicles through the Vehicles menu.') }}</p>
            </div>
        @else
            <div class="mr-calendar-scroll">
                <div class="mr-calendar-grid">
                    <div class="mr-calendar-corner">{{ __('Vehicle') }}</div>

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

                    @foreach ($calendar['vehicles'] as $vehicle)
                        <div class="mr-calendar-room">
                            <strong>{{ $vehicle->name }}</strong>
                            <span>
                                {{ $vehicle->plate_number }}
                                · {{ __(':count people', ['count' => $vehicle->capacity]) }}
                            </span>
                            <small>
                                {{ substr($vehicle->available_from, 0, 5) }}
                                –{{ substr($vehicle->available_until, 0, 5) }}
                            </small>
                        </div>

                        @foreach ($calendar['days'] as $day)
                            @php
                                $key = $vehicle->id.'|'.$day->format('Y-m-d');
                                $dayBookings = $calendar['bookings']->get($key, collect());
                            @endphp

                            <div @class([
                                'mr-calendar-cell',
                                'is-today' => $day->isToday(),
                            ])>
                                @forelse ($dayBookings as $booking)
                                    @php
                                        $canView = auth()->user()?->can('view', $booking) === true;
                                        $canEdit = \App\Filament\Resources\VehicleBookings\VehicleBookingResource::canEdit($booking);
                                    @endphp

                                    <a
                                        href="{{ $canEdit
                                            ? \App\Filament\Resources\VehicleBookings\VehicleBookingResource::getUrl('edit', ['record' => $booking])
                                            : \App\Filament\Resources\VehicleBookings\VehicleBookingResource::getUrl('index') }}"
                                        class="mr-calendar-event"
                                        wire:navigate
                                    >
                                        <time>
                                            {{ $booking->start_at->format('H:i') }}
                                            –{{ $booking->end_at->format('H:i') }}
                                        </time>
                                        <strong>{{ $canView ? $booking->destination : __('Booked') }}</strong>
                                        <span>{{ $canView ? ($booking->requester?->name ?? '-') : __('Reserved') }}</span>
                                    </a>
                                @empty
                                    @if ($day->copy()->endOfDay()->isPast())
                                        <span class="mr-calendar-open is-past">
                                            <span>{{ __('Past') }}</span>
                                        </span>
                                    @elseif ($this->canCreateBooking())
                                        <a
                                            href="{{ $this->getBookUrl($vehicle->id, $day->format('Y-m-d')) }}"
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
