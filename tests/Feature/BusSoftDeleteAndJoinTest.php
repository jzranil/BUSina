<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\BusRoute;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusSoftDeleteAndJoinTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->employee = User::factory()->employee()->create();
    }

    public function test_schedule_list_joins_bus_and_route_columns_and_searches_them(): void
    {
        $bus = Bus::factory()->create(['bus_number' => 'BUS777']);
        $route = BusRoute::factory()->create(['route_name' => 'Manila – Vigan', 'departure_location' => 'Manila', 'destination' => 'Vigan']);
        Schedule::factory()->create(['bus_id' => $bus->bus_id, 'route_id' => $route->route_id]);
        Schedule::factory()->create(); // another trip that should not match the search

        $this->actingAs($this->employee)->get('/portal/schedules?q=Vigan')
            ->assertOk()
            ->assertSee('BUS777')
            ->assertViewHas('schedules', fn ($rows) => $rows->total() === 1
                && $rows->first()->bus_number === 'BUS777'        // column from the JOIN on buses
                && $rows->first()->route_name === 'Manila – Vigan'); // column from the JOIN on routes

        $this->actingAs($this->employee)->get('/portal/schedules?q=BUS777')
            ->assertViewHas('schedules', fn ($rows) => $rows->total() === 1);
    }

    public function test_deleting_a_bus_soft_deletes_it_and_restore_brings_it_back(): void
    {
        $bus = Bus::factory()->create(['bus_number' => 'BUS900']);

        $this->actingAs($this->employee)->delete("/portal/buses/{$bus->bus_id}")
            ->assertRedirect(route('portal.buses.index'))
            ->assertSessionHas('success');

        // The row is kept; only deleted_at is filled
        $this->assertSoftDeleted('buses', ['bus_id' => $bus->bus_id]);
        $this->assertDatabaseHas('buses', ['bus_id' => $bus->bus_id]);
        $this->actingAs($this->employee)->get('/portal/buses')
            ->assertViewHas('buses', fn ($rows) => ! $rows->pluck('bus_number')->contains('BUS900'));
        $this->actingAs($this->employee)->get("/portal/buses/{$bus->bus_id}")->assertNotFound();

        $this->actingAs($this->employee)->patch("/portal/buses/{$bus->bus_id}/restore")
            ->assertRedirect(route('portal.buses.index'))
            ->assertSessionHas('success');

        $this->assertNotSoftDeleted('buses', ['bus_id' => $bus->bus_id]);
        $this->actingAs($this->employee)->get('/portal/buses')
            ->assertViewHas('buses', fn ($rows) => $rows->pluck('bus_number')->contains('BUS900'));

        $this->assertDatabaseHas('activity_logs', ['action' => 'bus.deleted']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'bus.restored']);
    }

    public function test_a_bus_with_only_past_trips_can_be_deleted_and_keeps_its_history(): void
    {
        $schedule = Schedule::factory()->create(['status' => 'completed', 'departure_date' => today()->subDays(2)->toDateString()]);
        $busNumber = $schedule->bus->bus_number;

        $this->actingAs($this->employee)->delete("/portal/buses/{$schedule->bus_id}")->assertSessionHas('success');
        $this->assertSoftDeleted('buses', ['bus_id' => $schedule->bus_id]);

        // Past trip still shows its bus, on the trip page and in the joined list
        $this->assertSame($busNumber, $schedule->fresh()->bus->bus_number);
        $this->actingAs($this->employee)->get("/portal/schedules/{$schedule->schedule_id}")->assertOk()->assertSee($busNumber);
        $this->actingAs($this->employee)->get('/portal/schedules')->assertOk()->assertSee($busNumber);
    }

    public function test_deleted_bus_cannot_be_scheduled_or_booked(): void
    {
        $schedule = Schedule::factory()->create(['departure_date' => today()->addDays(3)->toDateString()]);
        $schedule->bus->delete(); // e.g. archived directly; its trip must no longer be bookable

        $this->assertFalse($schedule->fresh()->isBookable());
        $this->assertFalse(Schedule::bookable()->whereKey($schedule->schedule_id)->exists());

        $this->actingAs($this->employee)->post('/portal/schedules', [
            'bus_id' => $schedule->bus_id,
            'route_id' => BusRoute::factory()->create()->route_id,
            'departure_date' => today()->addDays(2)->toDateString(),
            'departure_time' => '09:00',
        ])->assertSessionHasErrors('bus_id');
    }

    public function test_only_deleted_buses_can_be_restored(): void
    {
        $bus = Bus::factory()->create();

        $this->actingAs($this->employee)->patch("/portal/buses/{$bus->bus_id}/restore")->assertNotFound();
    }

    public function test_customers_cannot_delete_or_restore_buses(): void
    {
        $bus = Bus::factory()->create();
        $customer = User::factory()->customer()->create();

        $this->actingAs($customer)->delete("/portal/buses/{$bus->bus_id}")->assertForbidden();
        $this->assertNotSoftDeleted('buses', ['bus_id' => $bus->bus_id]);

        $bus->delete();
        $this->actingAs($customer)->patch("/portal/buses/{$bus->bus_id}/restore")->assertForbidden();
        $this->assertSoftDeleted('buses', ['bus_id' => $bus->bus_id]);
    }
}
