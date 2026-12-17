<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PolicyTermsTemplateTest extends TestCase
{
    public function test_policy_terms_admin_and_public_routes_are_registered(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());

        $expected = [
            'api/public/lookup/policy-terms' => 'throttle:public-api',
            'api/admin/policy-terms-template/index' => 'menu.permission:menu_pages_configurations,view',
            'api/admin/policy-terms-template/form-data' => 'menu.permission:menu_pages_configurations,view',
            'api/admin/policy-terms-template/store' => 'menu.permission:menu_pages_configurations,edit',
            'api/admin/policy-terms-template/archive' => 'menu.permission:menu_pages_configurations,edit',
            'api/admin/policy-terms-template/delete' => 'menu.permission:menu_pages_configurations,edit',
        ];

        foreach ($expected as $uri => $middlewareName) {
            $route = $routes->first(fn ($r) => $r->uri() === $uri);
            $this->assertNotNull($route, "Route {$uri} should exist.");
            $this->assertContains($middlewareName, $route->gatherMiddleware());
        }
    }

    public function test_public_lookup_validates_category(): void
    {
        $response = $this->postJson('/api/public/lookup/policy-terms', [
            'category' => 'invalid_category',
        ]);

        $response->assertStatus(203);
    }
}
