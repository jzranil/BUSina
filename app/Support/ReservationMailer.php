<?php

namespace App\Support;

use App\Models\Reservation;
use App\Notifications\ReservationStatusNotification;

use function Illuminate\Support\defer;

class ReservationMailer
{
    public static function send(Reservation $reservation, string $event, bool $canceledByStaff = false): void
    {
        $customer = $reservation->user;

        if (! $customer || ! $customer->isCustomer()) {
            return;
        }

        defer(fn () => rescue(
            fn () => $customer->notify(new ReservationStatusNotification($reservation, $event, $canceledByStaff))
        ));
    }
}
