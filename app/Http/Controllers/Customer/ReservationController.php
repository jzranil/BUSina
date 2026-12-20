<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeSeatsRequest;
use App\Http\Requests\StoreReservationRequest;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Services\ReservationService;
use App\Support\ReservationMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Customer side: "My Reservations". */
class ReservationController extends Controller
{
    public function __construct(private ReservationService $reservations) {}

    public function index(Request $request)
    {
        $reservations = $request->user()->reservations()
            ->with(['schedule.route', 'schedule.bus', 'seats'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('customer.reservations.index', [
            'reservations' => $reservations,
            'statuses' => Reservation::STATUSES,
        ]);
    }

    public function store(StoreReservationRequest $request, Schedule $schedule)
    {
        $data = $request->validated();

        $reservation = $this->reservations->create(
            $request->user(),
            $schedule,
            $data['passengers'],
            $data['contact_name'],
            $data['contact_number'],
        );
        ReservationMailer::send($reservation, 'submitted');

        return redirect()
            ->route('customer.reservations.show', $reservation)
            ->with('booked', true)
            ->with('success', "Reservation {$reservation->booking_code} was submitted and is waiting for approval.");
    }

    public function show(Reservation $reservation)
    {
        Gate::authorize('view', $reservation);
        $reservation->load(['schedule.route', 'schedule.bus', 'seats', 'reviewer']);

        return view('customer.reservations.show', compact('reservation'));
    }

    /** Seat map for moving a pending booking to other seats. */
    public function editSeats(Reservation $reservation)
    {
        Gate::authorize('changeSeats', $reservation);
        $reservation->load(['schedule.route', 'schedule.bus', 'seats']);

        $ownSeats = $reservation->seats->pluck('seat_number')->map(fn ($n) => (int) $n)->all();

        return view('customer.reservations.seats', [
            'reservation' => $reservation,
            // Seats held by other bookings; this booking's own seats show as selected, not occupied
            'takenSeats' => array_values(array_diff($reservation->schedule->takenSeatNumbers(), $ownSeats)),
        ]);
    }

    public function updateSeats(ChangeSeatsRequest $request, Reservation $reservation)
    {
        $this->reservations->changeSeats($reservation, $request->user(), $request->validated('passengers'));
        ReservationMailer::send($reservation, 'seats_changed');

        return redirect()
            ->route('customer.reservations.show', $reservation)
            ->with('success', 'Your seats were changed to '.$reservation->seats->pluck('seat_number')->sort()->implode(', ').'.');
    }

    public function cancel(Request $request, Reservation $reservation)
    {
        Gate::authorize('cancel', $reservation);
        $this->reservations->cancel($reservation, $request->user());
        ReservationMailer::send($reservation, 'canceled');

        return back()->with('success', "Reservation {$reservation->booking_code} was canceled.");
    }
}
