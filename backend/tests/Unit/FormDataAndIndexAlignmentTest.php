<?php

namespace Tests\Unit;

use App\Helpers\Common;
use App\Models\Child\Child;
use App\Models\Child\Tray\SubmittedList;
use App\Models\Settings\TeacherList;
use App\Models\User\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

class FormDataAndIndexAlignmentTest extends TestCase
{
    protected static bool $booted = false;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (! self::$booted) {
            $app = require __DIR__.'/../../bootstrap/app.php';
            $app->make(Kernel::class)->bootstrap();
            self::$booted = true;
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('audit.enabled', false);
        DB::purge('sqlite');

        Schema::create('users_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->boolean('active_status')->default(true);
            $table->boolean('super_user_role')->default(false);
            $table->timestamps();
        });

        Schema::create('users_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('school_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('status')->default('active');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('churches', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function test_common_validator_accepts_requests_arrays_and_objects(): void
    {
        $rules = ['name' => 'required|string'];

        // Request instance
        $request = Request::create('/test', 'POST', ['name' => 'John']);
        $validator1 = Common::validator($request, $rules);
        $this->assertNotNull($validator1);
        $this->assertFalse($validator1->fails());

        // Array
        $validator2 = Common::validator(['name' => 'Jane'], $rules);
        $this->assertNotNull($validator2);
        $this->assertFalse($validator2->fails());

        // Generic object
        $obj = (object) ['name' => 'Mary'];
        $validator3 = Common::validator($obj, $rules);
        $this->assertNotNull($validator3);
        $this->assertFalse($validator3->fails());

        // Validation failure
        $failObj = (object) [];
        $validator4 = Common::validator($failObj, $rules);
        $this->assertTrue($validator4->fails());
    }

    public function test_common_paginate_with_defaults_handles_limit_and_per_page(): void
    {
        $mockQuery = new class {
            public $limitReceived = null;
            public function paginate(int $limit) {
                $this->limitReceived = $limit;
                return ['limit' => $limit];
            }
        };

        // limit property
        $req1 = (object) ['limit' => 25];
        Common::paginateWithDefaults($mockQuery, $req1);
        $this->assertSame(25, $mockQuery->limitReceived);

        // per_page fallback
        $req2 = (object) ['per_page' => 40];
        Common::paginateWithDefaults($mockQuery, $req2);
        $this->assertSame(40, $mockQuery->limitReceived);

        // Clamps to max 100
        $req3 = (object) ['limit' => 500];
        Common::paginateWithDefaults($mockQuery, $req3);
        $this->assertSame(100, $mockQuery->limitReceived);
    }

    public function test_common_order_index_handles_both_sort_object_and_order_by(): void
    {
        $mockQuery = new class {
            public $orderByCalls = [];
            public function orderBy($column, $direction = 'asc') {
                $this->orderByCalls[] = [$column, $direction];
                return $this;
            }
        };

        $req1 = (object) ['sort' => ['field' => 'id', 'order' => 'desc']];
        Common::orderIndex($req1, $mockQuery, ['id', 'created_at']);
        $this->assertSame([['id', 'desc']], $mockQuery->orderByCalls);

        // Legacy format: { order_by, order_direction }
        $mockQuery->orderByCalls = [];
        $req2 = (object) ['order_by' => 'created_at', 'order_direction' => 'asc'];
        Common::orderIndex($req2, $mockQuery, ['id', 'created_at']);
        $this->assertSame([['created_at', 'asc']], $mockQuery->orderByCalls);
    }

    public function test_submitted_list_form_data_returns_options_and_null_data_when_no_id(): void
    {
        $res = SubmittedList::formData(new Request());

        $this->assertIsArray($res);
        $this->assertArrayHasKey('data', $res);
        $this->assertNull($res['data']);
        $this->assertArrayHasKey('statuses', $res);
        $this->assertArrayHasKey('email_types', $res);
        $this->assertContains('NOT_SENT', $res['statuses']);
    }

    public function test_user_form_data_returns_options_and_null_data_when_no_id(): void
    {
        $res = User::formData(new Request());

        $this->assertIsArray($res);
        $this->assertArrayHasKey('data', $res);
        $this->assertNull($res['data']);
        $this->assertArrayHasKey('statuses', $res);
        $this->assertArrayHasKey('roles', $res);
        $this->assertArrayHasKey('types', $res);
    }

    public function test_child_form_data_returns_options_and_null_data_when_no_id(): void
    {
        $res = Child::formData(new Request());

        $this->assertIsArray($res);
        $this->assertArrayHasKey('data', $res);
        $this->assertNull($res['data']);
        $this->assertArrayHasKey('statuses', $res);
        $this->assertArrayHasKey('sacraments', $res);
    }

    public function test_teacher_list_god_model_form_data_returns_options_and_null_data_when_no_id(): void
    {
        $res = TeacherList::formData(new Request());

        $this->assertIsArray($res);
        $this->assertArrayHasKey('data', $res);
        $this->assertNull($res['data']);
        $this->assertArrayHasKey('statuses', $res);
        $this->assertArrayHasKey('titles', $res);
        $this->assertContains('Principal', $res['titles']);
    }

    public function test_api_routes_exist_with_and_without_v1_prefix(): void
    {
        $routeCollection = Route::getRoutes();
        $uris = collect($routeCollection->getRoutes())->map(fn ($r) => $r->uri())->all();

        // Direct routes
        $this->assertContains('api/admin/login', $uris);
        $this->assertContains('api/admin/submitted-list/index', $uris);
        $this->assertContains('api/admin/submitted-list/form-data', $uris);

        // V1 aliased routes for frontend
        $this->assertContains('api/v1/admin/login', $uris);
        $this->assertContains('api/v1/admin/submitted-list/index', $uris);
        $this->assertContains('api/v1/admin/submitted-list/form-data', $uris);
    }

    public function test_controller_validate_index_request_enforces_bounds_and_extra_rules(): void
    {
        $controller = new class extends \App\Http\Controllers\Controller {
            public function check(Request $request, array $extra = [])
            {
                return $this->validateIndexRequest($request, $extra);
            }
        };

        // Empty payload is allowed (defaults apply in Common::paginateWithDefaults)
        $this->assertNull($controller->check(Request::create('/index', 'POST', [])));

        // Valid pagination, sort, and string/array search pass
        $this->assertNull($controller->check(Request::create('/index', 'POST', [
            'page' => 2,
            'limit' => 25,
            'sort' => ['field' => 'id', 'order' => 'desc'],
            'search' => ['field' => 'name', 'text' => 'mary'],
        ])));
        $this->assertNull($controller->check(Request::create('/index', 'POST', [
            'search' => 'mary',
        ])));

        // Invalid page (< 1) or limit (> 100) returns 203 ApiResponse
        $badPage = $controller->check(Request::create('/index', 'POST', ['page' => 0]));
        $this->assertNotNull($badPage);
        $this->assertSame(203, $badPage->getStatusCode());

        $badLimit = $controller->check(Request::create('/index', 'POST', ['limit' => 101]));
        $this->assertNotNull($badLimit);
        $this->assertSame(203, $badLimit->getStatusCode());

        // Extra required rule (e.g., child_id) is enforced
        $missingExtra = $controller->check(Request::create('/index', 'POST', []), ['child_id' => ['required', 'integer']]);
        $this->assertNotNull($missingExtra);
        $this->assertSame(203, $missingExtra->getStatusCode());
    }
}
