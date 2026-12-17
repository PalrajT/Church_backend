<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckMenuPermission;
use App\Models\User\Role;
use App\Models\User\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MenuPermissionMiddlewareTest extends TestCase
{
    public function test_unauthenticated_request_is_rejected_with_401(): void
    {
        $middleware = new CheckMenuPermission();
        $request = Request::create('/api/admin/church/index', 'POST');

        $response = $middleware->handle($request, fn () => response()->json(['ok' => true]), 'menu_pages_church_management', 'view');

        $this->assertSame(401, $response->getStatusCode());
    }

    public function test_super_user_bypasses_menu_permission_check(): void
    {
        $middleware = new CheckMenuPermission();
        $user = new User(['user_type' => 'Administrator']);
        $role = new Role(['super_user_role' => true, 'active_status' => true]);
        $user->setRelation('role', $role);

        $request = Request::create('/api/admin/church/index', 'POST');
        $request->setUserResolver(fn () => $user);

        $response = $middleware->handle($request, fn () => response()->json(['ok' => true]), 'menu_pages_church_management', 'view');

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_inactive_or_missing_role_receives_403(): void
    {
        $middleware = new CheckMenuPermission();
        $user = new User(['user_type' => 'Secretary']);
        $role = new Role([
            'super_user_role' => false,
            'active_status' => false,
            'user_access_menu_pages' => [],
        ]);
        $user->setRelation('role', $role);

        $request = Request::create('/api/admin/church/index', 'POST');
        $request->setUserResolver(fn () => $user);

        $response = $middleware->handle($request, fn () => response()->json(['ok' => true]), 'menu_pages_church_management', 'view');

        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_middleware_enforces_has_menu_access_result(): void
    {
        $middleware = new CheckMenuPermission();

        $allowedUser = new class extends User {
            public function hasMenuAccess(string $refKey, ?string $actionKey = null): bool
            {
                return $refKey === 'menu_pages_church_management' && $actionKey === 'view';
            }
        };

        $request = Request::create('/api/admin/church/index', 'POST');
        $request->setUserResolver(fn () => $allowedUser);

        $allowed = $middleware->handle($request, fn () => response()->json(['ok' => true]), 'menu_pages_church_management', 'view');
        $this->assertSame(200, $allowed->getStatusCode());

        $denied = $middleware->handle($request, fn () => response()->json(['ok' => true]), 'menu_pages_church_management', 'delete');
        $this->assertSame(403, $denied->getStatusCode());
    }

    public function test_admin_routes_register_menu_permission_middleware(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());

        $expected = [
            'api/admin/dashboard/stats' => 'menu.permission:menu_pages_main_dashboard,view',
            'api/admin/church/index' => 'menu.permission:menu_pages_church_management,view',
            'api/admin/church/store' => 'menu.permission:menu_pages_church_management,create_new',
            'api/admin/user/index' => 'menu.permission:menu_pages_user_login_setting,view',
            'api/admin/role/index' => 'menu.permission:menu_pages_user_roles_setting,view',
            'api/admin/child/index' => 'menu.permission:menu_pages_students_list,view',
            'api/admin/submitted-list/index' => 'menu.permission:menu_pages_admission_tray,view',
            'api/admin/enrolment-form/send' => 'menu.permission:menu_pages_enrolment_forms,send',
        ];

        foreach ($expected as $uri => $middlewareName) {
            $route = $routes->first(fn ($r) => $r->uri() === $uri);
            $this->assertNotNull($route, "Route {$uri} should exist.");
            $this->assertContains($middlewareName, $route->gatherMiddleware());
        }
    }
}
