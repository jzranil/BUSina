<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * All reservation state changes go through here, so seat holding,
 * fares and activity logs stay consistent everywhere.
 *
 * Status flow:  pending → approved | rejected,   pending/approved → canceled
 * Rejecting or canceling releases the seats so others can book them.
 */
class ReservationService
{
    public const MAX_SEATS_PER_BOOKING = 10;

    /**
     * @param  array<int, array{seat_number:int, passenger_name:string}>  $passengers
     */
    public function create(User $customer, Schedule $schedule, array $passengers, string $contactName, string $contactNumber): Reservation
    {
        $schedule->loadMissing('bus', 'route');

        if (! $schedule->isBookable()) {
            throw ValidationException::withMessages([
                'schedule' => 'This trip is no longer open for booking.',
            ]);
        }

        $seatNumbers = array_map('intval', array_column($passengers, 'seat_number'));

        try {
            return DB::transaction(function () use ($customer, $schedule, $passengers, $seatNumbers, $contactName, $contactNumber) {
                $taken = $schedule->heldSeats()->whereIn('seat_number', $seatNumbers)->pluck('seat_number');

                if ($taken->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'passengers' => 'Seat '.$taken->sort()->implode(', ').' was just taken by someone else. Please choose another seat.',
                    ]);
                }

                $reservation = Reservation::create([
                    'booking_code' => $this->newBookingCode(),
                    'schedule_id' => $schedule->schedule_id,
                    'user_id' => $customer->user_id,
                    'contact_name' => $contactName,
                    'contact_number' => $contactNumber,
                    'passenger_count' => count($passengers),
                    'total_fare' => $schedule->route->fare * count($passengers),
                    'status' => 'pending',
                ]);

                foreach ($passengers as $passenger) {
                    $reservation->seats()->create([
                        'schedule_id' => $schedule->schedule_id,
                        'seat_number' => (int) $passenger['seat_number'],
                        'passenger_name' => $passenger['passenger_name'],
                        'is_held' => true,
                    ]);
                }

                ActivityLogger::log(
                    'reservation.created',
                    "{$customer->name} reserved seat ".implode(', ', $seatNumbers)." ({$reservation->booking_code}) on {$schedule->label()}",
                    $reservation,
                    $customer,
                );

                return $reservation;
            });
        } catch (UniqueConstraintViolationException) {
            // Two customers submitted the same seat at the same moment; the database index caught it.
            throw ValidationException::withMessages([
                'passengers' => 'One of your seats was just taken by someone else. Please choose again.',
            ]);
        }
    }

    public function approve(Reservation $reservation, User $staff): Reservation
    {
        $this->ensureStatus($reservation, ['pending'], 'Only pending reservations can be approved.');

        $reservation->update([
            'status' => 'approved',
            'reviewed_by' => $staff->user_id,
            'reviewed_at' => now(),
        ]);

        ActivityLogger::log('reservation.approved', "{$staff->name} approved {$reservation->booking_code}", $reservation, $staff);

        return $reservation;
    }

    public function reject(Reservation $reservation, User $staff, ?string $remarks = null): Reservation
    {
        $this->ensureStatus($reservation, ['pending'], 'Only pending reservations can be rejected.');

        DB::transaction(function () use ($reservation, $staff, $remarks) {
            $reservation->update([
                'status' => 'rejected',
                'reviewed_by' => $staff->user_id,
                'reviewed_at' => now(),
                'remarks' => $remarks,
            ]);
            $this->releaseSeats($reservation);
        });

        ActivityLogger::log('reservation.rejected', "{$staff->name} rejected {$reservation->booking_code}".($remarks ? ": {$remarks}" : ''), $reservation, $staff);

        return $reservation;
    }

    /**
     * Customer moves a pending booking to other seats (same number of passengers, so the fare is unchanged).
     * Runs in one transaction: if any new seat was just taken, nothing changes.
     *
     * @param  array<int, array{seat_number:int, passenger_name:string}>  $passengers
     */
    public function changeSeats(Reservation $reservation, User $actor, array $passengers): Reservation
    {
        $this->ensureStatus($reservation, ['pending'], 'Seats can only be changed while the reservation is pending approval.');

        $reservation->loadMissing('schedule.bus', 'schedule.route', 'seats');
        $schedule = $reservation->schedule;

        if (! $schedule->isBookable()) {
            throw ValidationException::withMessages(['schedule' => 'This trip is no longer open, so seats cannot be changed.']);
        }
        if (count($passengers) !== $reservation->passenger_count) {
            throw ValidationException::withMessages(['passengers' => "Choose exactly {$reservation->passenger_count} seat(s)."]);
        }

        $oldSeats = $reservation->seats->pluck('seat_number')->sort()->implode(', ');
        $newNumbers = array_map('intval', array_column($passengers, 'seat_number'));

        try {
            DB::transaction(function () use ($reservation, $schedule, $passengers, $newNumbers) {
                // Seats taken by OTHER bookings (this booking's own seats are free to keep or swap)
                $taken = $schedule->heldSeats()
                    ->where('reservation_id', '!=', $reservation->reservation_id)
                    ->whereIn('seat_number', $newNumbers)
                    ->pluck('seat_number');

                if ($taken->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'passengers' => 'Seat '.$taken->sort()->implode(', ').' was just taken by someone else. Please choose another seat.',
                    ]);
                }

                $reservation->seats()->delete();
                foreach ($passengers as $passenger) {
                    $reservation->seats()->create([
                        'schedule_id' => $schedule->schedule_id,
                        'seat_number' => (int) $passenger['seat_number'],
                        'passenger_name' => $passenger['passenger_name'],
                        'is_held' => true,
                    ]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'passengers' => 'One of your new seats was just taken by someone else. Please choose again.',
            ]);
        }

        $newSeats = collect($newNumbers)->sort()->implode(', ');
        ActivityLogger::log('reservation.seats_changed', "{$actor->name} changed seats on {$reservation->booking_code} from {$oldSeats} to {$newSeats}", $reservation, $actor);

        return $reservation->load('seats');
    }

    /** Trip day: staff confirm the approved passengers got on the bus. Seats stay taken. */
    public function markBoarded(Reservation $reservation, User $staff): Reservation
    {
        $this->ensureStatus($reservation, ['approved'], 'Only approved reservations can be marked as boarded.');

        $reservation->loadMissing('schedule');
        if ($reservation->schedule->departure_date->isAfter(today())) {
            throw ValidationException::withMessages([
                'status' => 'Passengers can be marked as boarded only on the day of the trip.',
            ]);
        }

        $reservation->update(['status' => 'boarded', 'boarded_at' => now()]);

        ActivityLogger::log('reservation.boarded', "{$staff->name} marked {$reservation->booking_code} as boarded", $reservation, $staff);

        return $reservation;
    }

    public function cancel(Reservation $reservation, User $actor): Reservation
    {
        $this->ensureStatus($reservation, ['pending', 'approved'], 'This reservation can no longer be canceled.');

        DB::transaction(function () use ($reservation) {
            $reservation->update(['status' => 'canceled']);
            $this->releaseSeats($reservation);
        });

        ActivityLogger::log('reservation.canceled', "{$actor->name} canceled {$reservation->booking_code}", $reservation, $actor);

        return $reservation;
    }

    private function releaseSeats(Reservation $reservation): void
    {
        $reservation->seats()->update(['is_held' => null]);
    }

    private function ensureStatus(Reservation $reservation, array $allowed, string $message): void
    {
        if (! in_array($reservation->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    /** e.g. BSN-7K2Q9X */
    private function newBookingCode(): string
    {
        do {
            $code = 'BSN-'.Str::upper(Str::random(6));
        } while (Reservation::where('booking_code', $code)->exists());

        return $code;
    }
}
