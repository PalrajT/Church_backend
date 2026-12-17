<?php

namespace Tests\Feature;

use App\Models\Child\Child;
use App\Models\Child\ChildRefund;
use App\Models\Child\Receipt;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ChildRefundTest extends TestCase
{
    public function test_refund_routes_are_registered_with_proper_role_gating(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());

        foreach (['api/admin/child/refund/index', 'api/admin/child/refund/form-data'] as $uri) {
            $route = $routes->first(fn ($r) => $r->uri() === $uri);
            $this->assertNotNull($route, "Route {$uri} should exist.");
        }

        foreach (['api/admin/child/refund/store', 'api/admin/child/refund/delete'] as $uri) {
            $route = $routes->first(fn ($r) => $r->uri() === $uri);
            $this->assertNotNull($route, "Route {$uri} should exist.");
            $this->assertContains('user.type:Administrator,Consultant', $route->gatherMiddleware());
        }
    }

    public function test_payment_summary_accounts_for_completed_refunds(): void
    {
        $child = new Child(['invoice_amount' => 105.0]);
        $child->setRelation('receipts', new Collection([
            new Receipt(['amount' => 105.0, 'base_amount' => 105.0, 'payment_type' => 'registration', 'status' => 'completed']),
        ]));
        $child->setRelation('refunds', new Collection([
            new ChildRefund(['amount' => 105.0, 'status' => 'completed']),
        ]));

        $summary = $child->paymentSummary();

        $this->assertSame(105.0, $summary['paid']);
        $this->assertSame(105.0, $summary['refunded']);
        $this->assertSame(0.0, $summary['net_paid']);
        $this->assertSame(105.0, $summary['balance']);
        $this->assertSame('refunded', $summary['status']);
    }
}
