<?php

namespace App\Support;

use App\Models\Reservation;
use App\Notifications\ReservationStatusNotification;

use function Illuminate\Support\defer;

/**
 * Sends reservation emails to the customer.
 *
 * The email goes out with defer(), after the page response has been sent, so a slow
 * mail server never slows down booking or approving. rescue() makes sure a mail
 * failure is only logged and never breaks the action itself.
 *
 * Called from the controllers (not ReservationService), so seeders do not send emails.
 */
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
