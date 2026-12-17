<?php

namespace Tests\Feature;

use App\Models\Child\Tray\SubmittedList;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WaitingAndUnpaidQueueTest extends TestCase
{
    public function test_waiting_and_unpaid_queue_routes_are_registered(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());

        $expected = [
            'api/admin/submitted-list/waiting-list' => 'menu.permission:menu_pages_admission_tray,view',
            'api/admin/submitted-list/unpaid-list' => 'menu.permission:menu_pages_admission_tray,view',
            'api/v1/admin/submitted-list/waiting-list' => 'menu.permission:menu_pages_admission_tray,view',
            'api/v1/admin/submitted-list/unpaid-list' => 'menu.permission:menu_pages_admission_tray,view',
        ];

        foreach ($expected as $uri => $middlewareName) {
            $route = $routes->first(fn ($r) => $r->uri() === $uri);
            $this->assertNotNull($route, "Route {$uri} should exist.");
            $this->assertContains($middlewareName, $route->gatherMiddleware());
        }
    }

    public function test_waiting_and_unpaid_status_constants_match_master_ids(): void
    {
        $this->assertSame(8, SubmittedList::APP_STATUS_WAITING_LIST);
        $this->assertSame(10, SubmittedList::APP_STATUS_NOTPAID_WAITING_LIST);
    }
}
