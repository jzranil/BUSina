<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BoardingReportsSeatsTest extends TestCase
{
    use RefreshDatabase;

    private Schedule $trip;

    private User $customer;

    private User $employee;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->trip = Schedule::factory()->create(); // departs in 3 days, 45-seat bus, fare 750
        $this->customer = User::factory()->customer()->create();
        $this->employee = User::factory()->employee()->create();
        $this->service = app(ReservationService::class);
    }

    private function book(array $seats, ?User $customer = null): Reservation
    {
        return $this->service->create(
            $customer ?? $this->customer,
            $this->trip,
            array_map(fn ($s) => ['seat_number' => $s, 'passenger_name' => "Passenger {$s}"], $seats),
            'Juan Dela Cruz',
            '09171234567',
        );
    }

    // ---- Boarded status -------------------------------------------------------------

    public function test_staff_mark_approved_passengers_boarded_on_the_trip_day(): void
    {
        $reservation = $this->book([3, 4]);
        $this->service->approve($reservation, $this->employee);
        $this->trip->update(['departure_date' => today()->toDateString()]); // trip day

        $this->actingAs($this->employee)->patch("/portal/reservations/{$reservation->reservation_id}/board")
            ->assertSessionHas('success');

        $reservation->refresh();
        $this->assertSame('boarded', $reservation->status);
        $this->assertNotNull($reservation->boarded_at);
        $this->assertSame([3, 4], collect($this->trip->takenSeatNumbers())->sort()->values()->all(), 'Boarded seats stay taken');
        $this->assertDatabaseHas('activity_logs', ['action' => 'reservation.boarded']);
    }

    public function test_boarding_is_refused_before_the_trip_day_or_when_not_approved(): void
    {
        $approved = $this->book([1]);
        $this->service->approve($approved, $this->employee);
        $pending = $this->book([2]);

        $this->actingAs($this->employee)->patch("/portal/reservations/{$approved->reservation_id}/board")->assertSessionHasErrors('status');
        $this->assertSame('approved', $approved->fresh()->status);

        $this->trip->update(['departure_date' => today()->toDateString()]);
        $this->actingAs($this->employee)->patch("/portal/reservations/{$pending->reservation_id}/board")->assertSessionHasErrors('status');
        $this->assertSame('pending', $pending->fresh()->status);
    }

    public function test_customers_cannot_mark_boarded_or_cancel_after_boarding(): void
    {
        $reservation = $this->book([5]);
        $this->service->approve($reservation, $this->employee);

        $this->actingAs($this->customer)->patch("/portal/reservations/{$reservation->reservation_id}/board")->assertForbidden();

        $this->trip->update(['departure_date' => today()->toDateString(), 'departure_time' => '23:59:00']);
        $this->service->markBoarded($reservation->fresh(), $this->employee);
        $this->actingAs($this->customer)->patch("/my/reservations/{$reservation->reservation_id}/cancel")->assertForbidden();
        $this->actingAs($this->customer)->get("/my/reservations/{$reservation->reservation_id}")->assertOk()->assertSee('You have boarded');
    }

    // ---- Reports --------------------------------------------------------------------

    public function test_admin_sees_report_totals_for_the_date_range(): void
    {
        $admin = User::factory()->admin()->create();
        $paid = $this->book([1, 2]);                // 1,500
        $this->service->approve($paid, $this->employee);
        $this->book([3]);                           // pending: not counted as revenue

        $range = ['from' => today()->toDateString(), 'to' => today()->addDays(7)->toDateString()];

        $this->actingAs($admin)->get('/portal/reports?'.http_build_query($range))
            ->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['revenue'] === 1500.0 && $s['bookings'] === 2 && $s['passengers'] === 2 && $s['trips'] === 1)
            ->assertSee('₱1,500.00');

        // Outside the range: nothing
        $this->actingAs($admin)->get('/portal/reports?from=2020-01-01&to=2020-01-31')
            ->assertViewHas('summary', fn ($s) => $s['bookings'] === 0);
    }

    public function test_admin_can_download_csv_reports(): void
    {
        $admin = User::factory()->admin()->create();
        $reservation = $this->book([7]);
        $range = 'from='.today()->toDateString().'&to='.today()->addDays(7)->toDateString();

        $csv = $this->actingAs($admin)->get("/portal/reports/export?type=reservations&{$range}");
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $body = $csv->streamedContent();
        $this->assertStringContainsString('Booking code', $body);
        $this->assertStringContainsString($reservation->booking_code, $body);

        $routes = $this->actingAs($admin)->get("/portal/reports/export?type=routes&{$range}")->streamedContent();
        $this->assertStringContainsString('Occupancy %', $routes);
        $this->assertStringContainsString($this->trip->route->route_name, $routes);

        $this->assertDatabaseHas('activity_logs', ['action' => 'report.exported']);
    }

    public function test_reports_are_admin_only_and_validate_dates(): void
    {
        $this->actingAs($this->employee)->get('/portal/reports')->assertForbidden();
        $this->actingAs($this->employee)->get('/portal/reports/export')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/portal/reports?from=2026-12-31&to=2026-12-01')->assertSessionHasErrors('to');
    }

    // ---- Changing seats -------------------------------------------------------------

    private function changeSeats(Reservation $reservation, array $seats, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->customer)->put("/my/reservations/{$reservation->reservation_id}/seats", [
            'passengers' => array_map(fn ($s) => ['seat_number' => $s, 'passenger_name' => "New {$s}"], $seats),
        ]);
    }

    public function test_customer_can_move_a_pending_booking_to_other_seats(): void
    {
        $reservation = $this->book([1, 2]);

        $this->actingAs($this->customer)->get("/my/reservations/{$reservation->reservation_id}/seats")->assertOk();

        // Keep seat 2, swap seat 1 for seat 10
        $this->changeSeats($reservation, [2, 10])
            ->assertRedirect(route('customer.reservations.show', $reservation))
            ->assertSessionHas('success');

        $this->assertSame([2, 10], collect($this->trip->takenSeatNumbers())->sort()->values()->all(), 'Seat 1 is free again');
        $this->assertSame('pending', $reservation->fresh()->status);
        $this->assertEquals(1500, $reservation->fresh()->total_fare);
        $this->assertDatabaseHas('reservation_seats', ['reservation_id' => $reservation->reservation_id, 'seat_number' => 10, 'passenger_name' => 'New 10']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'reservation.seats_changed']);
    }

    public function test_cannot_move_to_a_seat_someone_else_holds_or_change_the_passenger_count(): void
    {
        $mine = $this->book([1]);
        $this->book([5], User::factory()->customer()->create());

        $this->changeSeats($mine, [5])->assertSessionHasErrors('passengers');
        $this->changeSeats($mine, [6, 7])->assertSessionHasErrors('passengers');
        $this->assertSame([1, 5], collect($this->trip->takenSeatNumbers())->sort()->values()->all());
    }

    public function test_only_the_owner_can_change_seats_and_only_while_pending(): void
    {
        $reservation = $this->book([1]);

        $stranger = User::factory()->customer()->create();
        $this->actingAs($stranger)->get("/my/reservations/{$reservation->reservation_id}/seats")->assertForbidden();
        $this->changeSeats($reservation, [9], $stranger)->assertForbidden();

        $this->service->approve($reservation, $this->employee);
        $this->actingAs($this->customer)->get("/my/reservations/{$reservation->reservation_id}/seats")->assertForbidden();
        $this->changeSeats($reservation, [9])->assertForbidden();
        $this->assertSame([1], $this->trip->takenSeatNumbers());
    }
}
