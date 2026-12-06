<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\BusRoute;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JoinAndSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->employee = User::factory()->employee()->create();
    }

    public function test_schedules_page_shows_joined_bus_and_route_details(): void
    {
        $bus = Bus::factory()->create(['bus_number' => 'BUS777']);
        $route = BusRoute::factory()->create(['route_name' => 'Manila – Vigan', 'departure_location' => 'Manila', 'destination' => 'Vigan']);
        Schedule::factory()->create(['bus_id' => $bus->bus_id, 'route_id' => $route->route_id]);
        Schedule::factory()->create(); // another trip that should not match the search

        $this->actingAs($this->employee)->get('/portal/schedules?q=Vigan')
            ->assertOk()
            ->assertSee('BUS777')
            ->assertSee('Manila – Vigan')
            ->assertViewHas('schedules', fn ($rows) => $rows->total() === 1
                && $rows->first()->bus_number === 'BUS777'       // alias from the JOIN on buses
                && $rows->first()->route_name === 'Manila – Vigan'); // alias from the JOIN on routes
    }

    public function test_deleting_a_bus_archives_it_and_restore_brings_it_back(): void
    {
        $bus = Bus::factory()->create(['bus_number' => 'BUS900']);

        // Delete: row stays, deleted_at gets a timestamp
        $this->actingAs($this->employee)->delete("/portal/buses/{$bus->bus_id}")
            ->assertRedirect(route('portal.buses.index'))
            ->assertSessionHas('success');
        $this->assertSoftDeleted('buses', ['bus_id' => $bus->bus_id]);
        $this->assertDatabaseHas('buses', ['bus_id' => $bus->bus_id]);

        $this->actingAs($this->employee)->get('/portal/buses')
            ->assertViewHas('buses', fn ($rows) => ! $rows->pluck('bus_number')->contains('BUS900'));
        $this->actingAs($this->employee)->get('/portal/buses/archived')
            ->assertOk()
            ->assertViewHas('buses', fn ($rows) => $rows->pluck('bus_number')->contains('BUS900'));

        // Restore: deleted_at back to NULL
        $this->actingAs($this->employee)->post("/portal/buses/{$bus->bus_id}/restore")
            ->assertRedirect(route('portal.buses.archived'))
            ->assertSessionHas('success');
        $this->assertNotSoftDeleted('buses', ['bus_id' => $bus->bus_id]);
        $this->actingAs($this->employee)->get('/portal/buses')
            ->assertViewHas('buses', fn ($rows) => $rows->pluck('bus_number')->contains('BUS900'));

        $this->assertDatabaseHas('activity_logs', ['action' => 'bus.deleted']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'bus.restored']);
    }

    public function test_a_bus_with_upcoming_trips_cannot_be_archived(): void
    {
        $schedule = Schedule::factory()->create(); // departs in 3 days

        $this->actingAs($this->employee)->delete("/portal/buses/{$schedule->bus_id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted('buses', ['bus_id' => $schedule->bus_id]);
    }

    public function test_only_archived_buses_can_be_restored(): void
    {
        $bus = Bus::factory()->create();

        $this->actingAs($this->employee)->post("/portal/buses/{$bus->bus_id}/restore")->assertNotFound();
    }

    public function test_archived_bus_keeps_its_past_trips_and_is_not_bookable(): void
    {
        $schedule = Schedule::factory()->create(['status' => 'completed', 'departure_date' => today()->subDays(2)->toDateString()]);
        $schedule->bus->delete();

        // History still shows the archived bus
        $this->assertSame($schedule->bus->bus_number, $schedule->fresh()->bus->bus_number);
        $this->actingAs($this->employee)->get("/portal/schedules/{$schedule->schedule_id}")->assertOk();

        // And it cannot be picked for a new trip
        $this->actingAs($this->employee)->post('/portal/schedules', [
            'bus_id' => $schedule->bus_id,
            'route_id' => BusRoute::factory()->create()->route_id,
            'departure_date' => today()->addDays(2)->toDateString(),
            'departure_time' => '09:00',
        ])->assertSessionHasErrors('bus_id');
    }

    public function test_customers_cannot_archive_or_restore(): void
    {
        $bus = Bus::factory()->create();
        $customer = User::factory()->customer()->create();

        $this->actingAs($customer)->delete("/portal/buses/{$bus->bus_id}")->assertForbidden();
        $this->actingAs($customer)->get('/portal/buses/archived')->assertForbidden();
        $this->assertNotSoftDeleted('buses', ['bus_id' => $bus->bus_id]);
    }
}
