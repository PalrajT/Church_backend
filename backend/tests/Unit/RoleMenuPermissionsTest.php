<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\Settings\RoleController;
use App\Http\Middleware\CheckMenuPermission;
use App\Models\System\MenuAction;
use App\Models\System\MenuPage;
use App\Models\User\Role;
use App\Models\User\Type;
use App\Models\User\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemMenuSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RoleMenuPermissionsTest extends TestCase
{
    private function withInMemoryRbacDb(callable $callback): void
    {
        $originalDefault = Config::get('database.default');
        Config::set('database.connections.sqlite_rbac_test', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        Config::set('database.default', 'sqlite_rbac_test');
        DB::purge('sqlite_rbac_test');

        try {
            $schema = Schema::connection('sqlite_rbac_test');

            $schema->create('users_roles', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name')->unique();
                $table->string('description')->nullable();
                $table->boolean('super_user_role')->default(false);
                $table->json('user_access_menu_pages')->nullable();
                $table->boolean('active_status')->default(true);
                $table->integer('created_user_id')->nullable();
                $table->integer('updated_user_id')->nullable();
                $table->integer('deleted_user_id')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable();
            });

            $schema->create('users_types', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name')->unique();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });

            $schema->create('users_list', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('churches_id')->nullable();
                $table->string('uuid')->unique();
                $table->string('username');
                $table->string('display_name')->default('');
                $table->unsignedInteger('role_id')->nullable();
                $table->unsignedInteger('type_id')->nullable();
                $table->string('status')->default('active');
                $table->string('email');
                $table->string('mobile')->nullable();
                $table->string('password')->nullable();
                $table->timestamp('password_changed_at')->nullable();
                $table->integer('created_user_id')->nullable();
                $table->integer('updated_user_id')->nullable();
                $table->integer('deleted_user_id')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable();
            });

            $schema->create('system_menu_pages', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name');
                $table->string('ref_key')->unique();
                $table->unsignedInteger('parent_id')->nullable();
                $table->unsignedTinyInteger('level')->default(1);
                $table->unsignedInteger('display_order')->default(0);
                $table->boolean('active_status')->default(true);
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable();
            });

            $schema->create('system_menu_actions', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('menu_page_id');
                $table->string('name');
                $table->string('action_key');
                $table->boolean('active_status')->default(true);
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable();
            });

            $callback();
        } finally {
            Config::set('database.default', $originalDefault);
            DB::purge('sqlite_rbac_test');
        }
    }

    public function test_custom_role_permissions_and_super_user_isolation(): void
    {
        $this->withInMemoryRbacDb(function () {
            (new SystemMenuSeeder)->run();
            (new RoleSeeder)->run();
            $type = Type::create(['name' => 'Administrator']);

            $studentsPage = MenuPage::where('ref_key', 'menu_pages_students_list')->firstOrFail();
            $viewAction = MenuAction::where('menu_page_id', $studentsPage->id)->where('action_key', 'view')->firstOrFail();

            // Custom role with only students_list -> view
            $customRole = Role::create([
                'name' => 'Secretary',
                'super_user_role' => false,
                'user_access_menu_pages' => [
                    (string) $studentsPage->id => [$viewAction->id],
                ],
                'active_status' => true,
            ]);

            $secretary = User::create([
                'churches_id' => 1,
                'role_id' => $customRole->id,
                'type_id' => $type->id,
                'username' => 'sec1',
                'display_name' => 'Secretary One',
                'email' => 'sec1@example.test',
                'status' => 'active',
            ]);

            $this->assertFalse($secretary->isSuperUser());
            $this->assertFalse($secretary->hasAllMenuAccess());
            $this->assertTrue($secretary->hasMenuAccess('menu_pages_students_list'));
            $this->assertTrue($secretary->hasMenuAccess('menu_pages_students_list', 'view'));
            $this->assertFalse($secretary->hasMenuAccess('menu_pages_students_list', 'delete'));
            $this->assertFalse($secretary->hasMenuAccess('menu_pages_user_login_setting', 'view'));

            $menus = $secretary->getAllowedMenus();
            $this->assertArrayHasKey('menu_pages_students_list', $menus);
            $this->assertSame(1, $menus['menu_pages_students_list']['actions']['view']['show']);
            $this->assertArrayNotHasKey('delete', $menus['menu_pages_students_list']['actions']);

            // Parish role with super_user_role=true has all menu access, but isSuperUser() remains false (tenant-safe)
            $parishAllRole = Role::create([
                'name' => 'Parish Full Access',
                'super_user_role' => true,
                'active_status' => true,
            ]);

            $parishAdmin = User::create([
                'churches_id' => 2,
                'role_id' => $parishAllRole->id,
                'type_id' => $type->id,
                'username' => 'parish_all',
                'display_name' => 'Parish All',
                'email' => 'parish_all@example.test',
                'status' => 'active',
            ]);

            $this->assertFalse($parishAdmin->isSuperUser());
            $this->assertTrue($parishAdmin->hasAllMenuAccess());
            $this->assertTrue($parishAdmin->hasMenuAccess('menu_pages_user_login_setting', 'delete'));

            // Inactive role denies all access
            $customRole->update(['active_status' => false]);
            $secretary->refresh();
            $this->assertFalse($secretary->hasMenuAccess('menu_pages_students_list', 'view'));
            $this->assertSame([], $secretary->getAllowedMenus());
        });
    }

    public function test_check_menu_permission_middleware(): void
    {
        $this->withInMemoryRbacDb(function () {
            (new SystemMenuSeeder)->run();
            $type = Type::create(['name' => 'Administrator']);

            $studentsPage = MenuPage::where('ref_key', 'menu_pages_students_list')->firstOrFail();
            $viewAction = MenuAction::where('menu_page_id', $studentsPage->id)->where('action_key', 'view')->firstOrFail();

            $role = Role::create([
                'name' => 'Viewer',
                'super_user_role' => false,
                'user_access_menu_pages' => [(string) $studentsPage->id => [$viewAction->id]],
                'active_status' => true,
            ]);

            $user = User::create([
                'churches_id' => 1,
                'role_id' => $role->id,
                'type_id' => $type->id,
                'username' => 'viewer1',
                'display_name' => 'Viewer',
                'email' => 'viewer1@example.test',
                'status' => 'active',
            ]);

            $middleware = new CheckMenuPermission;

            $unauth = $middleware->handle(Request::create('/test', 'POST'), fn () => response()->json(['ok' => true]), 'menu_pages_students_list', 'view');
            $this->assertSame(401, $unauth->getStatusCode());

            $req = Request::create('/test', 'POST');
            $req->setUserResolver(fn () => $user);

            $allowed = $middleware->handle($req, fn () => response()->json(['ok' => true]), 'menu_pages_students_list', 'view');
            $this->assertSame(200, $allowed->getStatusCode());

            $denied = $middleware->handle($req, fn () => response()->json(['ok' => true]), 'menu_pages_students_list', 'delete');
            $this->assertSame(403, $denied->getStatusCode());
        });
    }

    public function test_role_controller_crud_and_protections(): void
    {
        $this->withInMemoryRbacDb(function () {
            (new SystemMenuSeeder)->run();
            (new RoleSeeder)->run();
            $type = Type::create(['name' => 'Administrator']);

            $superRole = Role::where('name', 'Super User')->firstOrFail();
            $adminRole = Role::where('name', 'Administrator')->firstOrFail();

            $superUser = User::create([
                'churches_id' => null,
                'role_id' => $superRole->id,
                'type_id' => $type->id,
                'username' => 'admin',
                'display_name' => 'Super User',
                'email' => 'admin@example.test',
                'status' => 'active',
            ]);

            $controller = new RoleController;

            // formData returns menu_tree
            $formReq = Request::create('/api/admin/role/form-data', 'POST');
            $formReq->setUserResolver(fn () => $superUser);
            $formRes = $controller->formData($formReq)->getData(true);
            $this->assertTrue($formRes['success']);
            $this->assertNotEmpty($formRes['data']['menu_tree']);

            // store creates a new custom role
            $studentsPage = MenuPage::where('ref_key', 'menu_pages_students_list')->firstOrFail();
            $storeReq = Request::create('/api/admin/role/store', 'POST', [
                'name' => 'Accountant',
                'description' => 'Finance role',
                'super_user_role' => false,
                'user_access_menu_pages' => [(string) $studentsPage->id => []],
            ]);
            $storeReq->setUserResolver(fn () => $superUser);
            $storeRes = $controller->store($storeReq)->getData(true);
            $this->assertTrue($storeRes['success']);
            $newRoleId = $storeRes['data']['id'];

            // index excludes Super User
            $indexReq = Request::create('/api/admin/role/index', 'POST');
            $indexReq->setUserResolver(fn () => $superUser);
            $indexRes = $controller->index($indexReq)->getData(true);
            $names = array_column($indexRes['data']['data'], 'name');
            $this->assertNotContains('Super User', $names);
            $this->assertContains('Accountant', $names);

            // Cannot delete Super User
            $delSuperReq = Request::create('/api/admin/role/delete', 'POST', ['id' => $superRole->id]);
            $delSuperReq->setUserResolver(fn () => $superUser);
            $this->assertSame(403, $controller->delete($delSuperReq)->getStatusCode());

            // Can delete unassigned custom role
            $delCustomReq = Request::create('/api/admin/role/delete', 'POST', ['id' => $newRoleId]);
            $delCustomReq->setUserResolver(fn () => $superUser);
            $delCustomRes = $controller->delete($delCustomReq)->getData(true);
            $this->assertTrue($delCustomRes['success']);

            // Cannot delete role assigned to a user
            User::create([
                'churches_id' => 1,
                'role_id' => $adminRole->id,
                'type_id' => $type->id,
                'username' => 'admin2',
                'display_name' => 'Admin Two',
                'email' => 'admin2@example.test',
                'status' => 'active',
            ]);
            $delAdminReq = Request::create('/api/admin/role/delete', 'POST', ['id' => $adminRole->id]);
            $delAdminReq->setUserResolver(fn () => $superUser);
            $delAdminRes = $controller->delete($delAdminReq)->getData(true);
            $this->assertFalse($delAdminRes['success']);
        });
    }
}
