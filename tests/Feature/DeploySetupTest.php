<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class DeploySetupTest extends TestCase
{
    public function test_requests_through_the_https_proxy_get_https_urls(): void
    {
        // A host's HTTPS proxy forwards the original scheme in X-Forwarded-Proto
        $this->get('/login', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'busina.example.app'])
            ->assertOk()
            ->assertSee('https://busina.example.app/login', false);
    }

    public function test_an_https_app_url_makes_every_link_https(): void
    {
        config(['app.url' => 'https://busina.example.app']);
        $this->app->getProvider(AppServiceProvider::class)->boot();

        $this->assertStringStartsWith('https://', URL::to('/trips'));
    }

    public function test_an_http_app_url_leaves_links_alone(): void
    {
        config(['app.url' => 'http://busina.example.app']);
        $this->app->getProvider(AppServiceProvider::class)->boot();

        $this->assertStringStartsWith('http://', URL::to('/trips'));
    }

    public function test_health_check_route_responds(): void
    {
        $this->get('/up')->assertOk();
    }
}
