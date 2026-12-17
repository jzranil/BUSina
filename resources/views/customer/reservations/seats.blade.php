{{-- Customer: move a pending booking to other seats. Same number of passengers, so the fare does not change. --}}
<x-site-layout title="Change Seats">
    @php
        $trip = $reservation->schedule;
        $count = $reservation->passenger_count;
        $current = $reservation->seats->sortBy('seat_number')
            ->map(fn ($s) => ['seat_number' => (int) $s->seat_number, 'passenger_name' => $s->passenger_name])->values();
        // After a failed submit, show what the customer had picked instead of the saved seats
        $initial = collect(old('passengers', $current->all()))
            ->map(fn ($p) => ['seat_number' => (int) ($p['seat_number'] ?? 0), 'passenger_name' => (string) ($p['passenger_name'] ?? '')])
            ->filter(fn ($p) => $p['seat_number'] > 0)->values();
    @endphp

    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8"
         x-data="seatPicker({ max: {{ $count }}, taken: @js($takenSeats), initial: @js($initial) })">
        <a href="{{ route('customer.reservations.show', $reservation) }}" class="mb-4 inline-flex items-center gap-1 text-sm font-medium text-slate-500 hover:text-slate-800">
            ← Back to {{ $reservation->booking_code }}
        </a>
        <x-flash />

        <x-page-header title="Change seats"
                       :subtitle="$trip->route->departure_location.' → '.$trip->route->destination.' · '.$trip->departsAt()->format('D, M j, Y g:i A')" />

        <div class="grid gap-6 lg:grid-cols-[auto_1fr]">
            <div class="card flex flex-col items-center p-5 sm:p-6">
                <p class="mb-4 self-start text-sm text-slate-600">
                    Your current seats: <strong>{{ $current->pluck('seat_number')->implode(', ') }}</strong>.
                    Tap a seat to unselect it, then pick a new one.
                </p>
                <x-seat-map :capacity="$trip->bus->seating_capacity" :taken="$takenSeats" interactive />
                <p x-show="notice" x-text="notice" x-cloak class="mt-4 max-w-xs rounded-lg bg-amber-50 px-3 py-2 text-center text-sm text-amber-800"></p>
            </div>

            <form method="POST" action="{{ route('customer.reservations.seats.update', $reservation) }}" class="card p-5 sm:p-6" novalidate>
                @csrf
                @method('PUT')
                <h2 class="text-lg font-semibold text-slate-900">Passengers</h2>
                <p class="text-sm text-slate-500"><span x-text="passengers.length"></span> of {{ $count }} seat(s) selected · fare stays ₱{{ number_format($reservation->total_fare, 2) }}</p>

                <div class="mt-5 space-y-3">
                    <template x-if="passengers.length === 0">
                        <div class="rounded-xl border-2 border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-500">
                            Tap an available seat on the map for each passenger.
                        </div>
                    </template>
                    <template x-for="(p, i) in passengers" :key="p.seat_number">
                        <div class="flex items-start gap-3 rounded-xl border border-slate-200 p-3">
                            <span class="mt-6 inline-flex h-10 w-12 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-sm font-bold text-white" x-text="p.seat_number"></span>
                            <input type="hidden" :name="`passengers[${i}][seat_number]`" :value="p.seat_number">
                            <div class="flex-1">
                                <label class="form-label" :for="`pname_${p.seat_number}`">Passenger name (seat <span x-text="p.seat_number"></span>)<span class="text-red-600"> *</span></label>
                                <input type="text" class="field" :id="`pname_${p.seat_number}`" :name="`passengers[${i}][passenger_name]`" x-model="p.passenger_name" maxlength="100" placeholder="Full name">
                            </div>
                            <button type="button" @click="toggle(p.seat_number)" class="mt-6 rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-red-600" :aria-label="`Remove seat ${p.seat_number}`">
                                <x-icon name="x" class="h-5 w-5" />
                            </button>
                        </div>
                    </template>
                    @error('passengers.*.seat_number') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    @error('passengers.*.passenger_name') <p class="text-sm text-red-600">Enter a name for every passenger.</p> @enderror
                </div>

                <div class="mt-6 flex flex-col gap-3 border-t border-slate-100 pt-6 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-xs text-slate-500" x-show="passengers.length !== max">
                        Select <span x-text="max - passengers.length"></span> more seat(s) to continue.
                    </p>
                    <div class="flex gap-3 sm:ml-auto">
                        <a href="{{ route('customer.reservations.show', $reservation) }}" class="btn-secondary">Cancel</a>
                        <button type="submit" class="btn-primary" :disabled="passengers.length !== max">Save new seats</button>
                    </div>
                </div>
                <p class="mt-3 text-xs text-slate-500">Your booking stays <strong>Pending Approval</strong>.</p>
            </form>
        </div>
    </div>
</x-site-layout>
