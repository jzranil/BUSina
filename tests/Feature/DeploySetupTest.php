<?php

namespace Tests\Feature;

use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeploySetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seed_loads_data_into_an_empty_database_only_once(): void
    {
        $this->artisan('busina:seed-demo')->expectsOutput('Demo data loaded.')->assertSuccessful();

        $users = User::count();
        $trips = Schedule::count();
        $this->assertGreaterThan(0, $users);
        $this->assertTrue(User::where('email', 'admin@busina.test')->exists());

        // Running it again on the next deploy changes nothing
        $this->artisan('busina:seed-demo')
            ->expectsOutput('Users already exist, so the demo data was not loaded again.')
            ->assertSuccessful();
        $this->assertSame($users, User::count());
        $this->assertSame($trips, Schedule::count());
    }

    public function test_requests_through_the_https_proxy_get_https_urls(): void
    {
        // Railway's proxy forwards the original scheme in X-Forwarded-Proto
        $this->get('/login', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'busina.example.app'])
            ->assertOk()
            ->assertSee('https://busina.example.app/login', false);
    }

    public function test_health_check_route_responds(): void
    {
        $this->get('/up')->assertOk();
    }
}
