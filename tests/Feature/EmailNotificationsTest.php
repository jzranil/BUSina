<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\User;
use App\Notifications\ReservationStatusNotification;
use App\Services\ReservationService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Schedule $trip;

    private User $customer;

    private User $employee;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer(); // run the deferred email right away so it can be asserted
        Notification::fake();

        $this->trip = Schedule::factory()->create();
        $this->customer = User::factory()->customer()->create();
        $this->employee = User::factory()->employee()->create();
        $this->service = app(ReservationService::class);
    }

    private function book(array $seats = [3]): Reservation
    {
        return $this->service->create(
            $this->customer,
            $this->trip,
            array_map(fn ($s) => ['seat_number' => $s, 'passenger_name' => "Passenger {$s}"], $seats),
            'Juan Dela Cruz',
            '09171234567',
        );
    }

    private function assertEmailed(string $event, ?bool $byStaff = null): void
    {
        Notification::assertSentTo($this->customer, ReservationStatusNotification::class,
            fn (ReservationStatusNotification $n) => $n->event === $event
                && ($byStaff === null || $n->canceledByStaff === $byStaff));
    }

    // ---- Booking status emails ------------------------------------------------------

    public function test_customer_is_emailed_when_they_book(): void
    {
        $this->actingAs($this->customer)->post("/trips/{$this->trip->schedule_id}/reserve", [
            'contact_name' => 'Juan Dela Cruz',
            'contact_number' => '09171234567',
            'passengers' => [['seat_number' => 7, 'passenger_name' => 'Juan Dela Cruz']],
        ])->assertRedirect();

        $this->assertEmailed('submitted');
    }

    public function test_customer_is_emailed_when_staff_approve_reject_or_cancel(): void
    {
        $approved = $this->book([1]);
        $this->actingAs($this->employee)->patch("/portal/reservations/{$approved->reservation_id}/approve");
        $this->assertEmailed('approved');

        $rejected = $this->book([2]);
        $this->actingAs($this->employee)->patch("/portal/reservations/{$rejected->reservation_id}/reject", ['remarks' => 'Bus is full']);
        $this->assertEmailed('rejected');

        $this->actingAs($this->employee)->patch("/portal/reservations/{$approved->reservation_id}/cancel");
        $this->assertEmailed('canceled', byStaff: true);
    }

    public function test_customer_is_emailed_when_they_cancel_or_change_seats(): void
    {
        $reservation = $this->book([4]);

        $this->actingAs($this->customer)->put("/my/reservations/{$reservation->reservation_id}/seats", [
            'passengers' => [['seat_number' => 9, 'passenger_name' => 'Passenger 4']],
        ])->assertSessionHas('success');
        $this->assertEmailed('seats_changed');

        $this->actingAs($this->customer)->patch("/my/reservations/{$reservation->reservation_id}/cancel");
        $this->assertEmailed('canceled', byStaff: false);
    }

    public function test_failed_actions_send_no_email(): void
    {
        $reservation = $this->book([5]);
        $this->service->approve($reservation, $this->employee);

        // Approving twice fails validation, so no second email goes out
        $this->actingAs($this->employee)->patch("/portal/reservations/{$reservation->reservation_id}/approve")
            ->assertSessionHasErrors('status');

        Notification::assertNothingSent();
    }

    public function test_email_content_has_booking_and_trip_details(): void
    {
        $reservation = $this->book([3, 4]);
        $this->service->reject($reservation, $this->employee, 'Trip overbooked');

        $html = (string) (new ReservationStatusNotification($reservation->fresh(), 'rejected'))
            ->toMail($this->customer)->render();

        $this->assertStringContainsString($reservation->booking_code, $html);
        $this->assertStringContainsString('Trip overbooked', $html);
        $this->assertStringContainsString('Seat 3: Passenger 3', $html);
        $this->assertStringContainsString($this->trip->route->route_name, $html);
    }

    public function test_a_mail_server_error_does_not_break_the_action(): void
    {
        Notification::swap(app(ChannelManager::class)); // real sending again
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);

        $reservation = $this->book([6]);
        $this->actingAs($this->employee)->patch("/portal/reservations/{$reservation->reservation_id}/approve")
            ->assertSessionHas('success');

        $this->assertSame('approved', $reservation->fresh()->status);
    }

    public function test_seeding_sends_no_emails(): void
    {
        $this->seed();

        Notification::assertNothingSent();
    }

    // ---- Email verification ---------------------------------------------------------

    public function test_new_sign_ups_get_a_verification_email_and_must_verify_before_booking(): void
    {
        $this->post('/register', [
            'name' => 'New Rider',
            'contact_number' => '09170000001',
            'email' => 'rider@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $user = User::where('email', 'rider@example.com')->first();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get('/my/dashboard')->assertRedirect(route('verification.notice'));
        $this->post("/trips/{$this->trip->schedule_id}/reserve", [])->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('rider@example.com');
    }

    public function test_accounts_created_by_an_admin_are_already_verified(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/portal/users', [
            'name' => 'New Clerk',
            'email' => 'clerk@busina.test',
            'role' => 'employee',
            'password' => 'clerk1234',
            'password_confirmation' => 'clerk1234',
        ])->assertRedirect(route('portal.users.index'));

        $this->assertNotNull(User::where('email', 'clerk@busina.test')->value('email_verified_at'));
    }
}
