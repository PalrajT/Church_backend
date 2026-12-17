<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrackApplicationTest extends TestCase
{
    public function test_track_application_validates_uuid_and_email(): void
    {
        $response = $this->postJson('/api/public/track-application', [
            'uuid' => 'not-a-uuid',
            'email' => 'not-an-email',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['uuid', 'email']);
    }

    public function test_track_application_routes_are_registered_with_rate_limiting(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());

        foreach (['api/public/track-application', 'api/v1/public/track-application'] as $uri) {
            $route = $routes->first(fn ($r) => $r->uri() === $uri);
            $this->assertNotNull($route, "Route {$uri} should exist.");
            $this->assertContains('throttle:verify-email', $route->gatherMiddleware());
        }
    }
}
