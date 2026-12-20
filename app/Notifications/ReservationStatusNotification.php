<?php

namespace App\Notifications;

use App\Models\Reservation;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Email to the customer whenever their reservation changes.
 *
 * Events: submitted, approved, rejected, canceled, seats_changed.
 * For "canceled", $canceledByStaff says whether the customer or BUSina staff canceled it.
 */
class ReservationStatusNotification extends Notification
{
    public const EVENTS = ['submitted', 'approved', 'rejected', 'canceled', 'seats_changed'];

    public function __construct(
        public Reservation $reservation,
        public string $event,
        public bool $canceledByStaff = false,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->reservation->loadMissing('schedule.route', 'schedule.bus', 'seats');
        $schedule = $r->schedule;
        $code = $r->booking_code;

        $mail = (new MailMessage)->greeting("Hi {$r->contact_name},");

        match ($this->event) {
            'submitted' => $mail->subject("Reservation received: {$code}")
                ->line("We received your reservation **{$code}**. It is now **pending approval**. We will email you again once our staff review it."),
            'approved' => $mail->subject("Reservation approved: {$code}")
                ->line("Good news! Your reservation **{$code}** has been **approved**. Your seats are confirmed.")
                ->line('Please be at the terminal at least 30 minutes before departure and show your booking code to the conductor.'),
            'rejected' => $mail->subject("Reservation not approved: {$code}")
                ->line("Sorry, your reservation **{$code}** was **not approved** and its seats were released.")
                ->when($r->remarks, fn (MailMessage $m) => $m->line("Reason: {$r->remarks}")),
            'canceled' => $mail->subject("Reservation canceled: {$code}")
                ->line($this->canceledByStaff
                    ? "Your reservation **{$code}** was **canceled by BUSina staff** and its seats were released. Please contact us if you have questions."
                    : "You canceled your reservation **{$code}**. Its seats were released."),
            'seats_changed' => $mail->subject("Seats changed: {$code}")
                ->line("Your seats on reservation **{$code}** were changed. It is still **pending approval**."),
        };

        // Line breaks are written as <br> because MailMessage joins plain new lines into one line
        $details = [
            'Route' => $schedule->route->route_name,
            'Departure' => $schedule->departsAt()->format('D, M j, Y g:i A'),
            'Bus' => $schedule->bus->bus_number,
            'Passengers' => $r->passenger_count,
            'Total fare' => '₱'.number_format((float) $r->total_fare, 2),
        ];
        $seats = $r->seats->sortBy('seat_number')
            ->map(fn ($s) => 'Seat '.e($s->seat_number).': '.e($s->passenger_name))
            ->implode('<br>');

        $mail->line(new HtmlString('<strong>Trip details</strong><br>'.collect($details)
            ->map(fn ($value, $label) => e($label).': '.e($value))
            ->implode('<br>')))
            ->line(new HtmlString('<strong>Seats</strong><br>'.$seats));

        if (in_array($this->event, ['rejected', 'canceled'], true)) {
            $mail->action('Find another trip', route('trips.index'));
        } else {
            $mail->action('View reservation', route('customer.reservations.show', $r));
        }

        return $mail->salutation('Thank you for riding with BUSina!');
    }
}
