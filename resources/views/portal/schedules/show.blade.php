<x-app-layout title="Trip">
    <x-page-header :title="$schedule->route->departure_location.' → '.$schedule->route->destination"
                   :subtitle="$schedule->departsAt()->format('l, F j, Y · g:i A').' – '.$schedule->arrivesAt()->format('g:i A')">
        <x-badge :status="$schedule->status" class="text-sm">{{ $schedule->statusLabel() }}</x-badge>
        <a href="{{ route('portal.schedules.edit', $schedule) }}" class="btn-secondary"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-[auto_1fr]">
        <div class="card flex flex-col items-center p-5">
            <div class="mb-4 w-full">
                <h2 class="font-semibold text-slate-900">Seat map</h2>
                <p class="text-sm text-slate-500">{{ count($takenSeats) }} of {{ $schedule->bus->seating_capacity }} seats taken · {{ $schedule->bus->bus_number }} ({{ $schedule->bus->typeLabel() }})</p>
            </div>
            <x-seat-map :capacity="$schedule->bus->seating_capacity" :taken="$takenSeats" />
        </div>

        <div class="card overflow-hidden">
            @php
                $onBoard = $schedule->reservations->where('status', 'boarded');
                $toBoard = $schedule->reservations->whereIn('status', ['approved', 'boarded']);
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
                <h2 class="font-semibold text-slate-900">Reservations on this trip</h2>
                @if ($toBoard->isNotEmpty())
                    <span class="text-sm text-slate-500">
                        Boarded: <strong class="text-slate-900">{{ $onBoard->sum('passenger_count') }}</strong> of {{ $toBoard->sum('passenger_count') }} approved passengers
                    </span>
                @endif
            </div>
            @if ($schedule->reservations->isEmpty())
                <x-empty-state icon="ticket" title="No reservations yet" />
            @else
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead><tr><th>Booking</th><th>Contact</th><th>Seats</th><th>Fare</th><th>Status</th><th class="text-right">Boarding</th></tr></thead>
                        <tbody>
                            @foreach ($schedule->reservations as $reservation)
                                @php $reservation->setRelation('schedule', $schedule); @endphp
                                <tr>
                                    <td><a href="{{ route('portal.reservations.show', $reservation) }}" class="font-mono font-semibold text-brand-700 hover:underline">{{ $reservation->booking_code }}</a></td>
                                    <td>
                                        <p class="font-medium text-slate-900">{{ $reservation->contact_name }}</p>
                                        <p class="text-xs text-slate-500">{{ $reservation->contact_number }}</p>
                                    </td>
                                    <td>{{ $reservation->seats->pluck('seat_number')->implode(', ') }}</td>
                                    <td>₱{{ number_format($reservation->total_fare, 2) }}</td>
                                    <td><x-badge :status="$reservation->status">{{ $reservation->statusLabel() }}</x-badge></td>
                                    <td class="text-right">
                                        @if ($reservation->canBeBoarded())
                                            <x-confirm-action :action="route('portal.reservations.board', $reservation)" method="PATCH" variant="success"
                                                              title="Mark {{ $reservation->booking_code }} as boarded?" message="Confirm that all {{ $reservation->passenger_count }} passenger(s) are on the bus." confirm="Mark boarded"
                                                              button-class="btn-success btn-sm">
                                                <x-icon name="bus" class="h-4 w-4" /> Mark boarded
                                            </x-confirm-action>
                                        @elseif ($reservation->boarded_at)
                                            <span class="text-xs text-slate-500">{{ $reservation->boarded_at->format('g:i A') }}</span>
                                        @elseif ($reservation->status === 'approved')
                                            <span class="text-xs text-slate-400">On trip day</span>
                                        @else
                                            <span class="text-xs text-slate-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
