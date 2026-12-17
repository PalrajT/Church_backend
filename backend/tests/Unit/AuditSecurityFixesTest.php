<?php

namespace Tests\Unit;

use App\AuditDrivers\CustomAuditLog;
use App\Events\Child\ChildStatusChanged;
use App\Events\Receipt\ReceiptIssued;
use App\Helpers\ApiResponse;
use App\Helpers\Token;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\Child\ChildController;
use App\Http\Controllers\Admin\Settings\QuestionBuilderController;
use App\Http\Controllers\Admin\Tray\SubmittedListController;
use App\Http\Controllers\Public\ApplicationController;
use App\Http\Controllers\Public\BaptismRegistrationController;
use App\Http\Controllers\Public\ExternalFormController;
use App\Http\Controllers\Public\PaymentController;
use App\Http\Middleware\AuthenticateApi;
use App\Http\Middleware\AuthenticateExternal;
use App\Http\Middleware\ResolveTenant;
use App\Http\Requests\Admin\Child\StoreRequest as AdminChildStoreRequest;
use App\Http\Requests\Admin\SubmittedList\ActionRequest;
use App\Http\Requests\PublicRegistrationRequest;
use App\Jobs\Email\SendMailJob;
use App\Jobs\Sync\NotifyRegistrationSyncFailure;
use App\Models\Child\Child;
use App\Models\Child\Receipt;
use App\Models\Child\Tray\SubmittedList;
use App\Models\ExternalForm\ExternalForm;
use App\Models\Payment\PaymentIntent;
use App\Models\Settings\FormOptionMaster;
use App\Models\Settings\FormOptionValue;
use App\Models\Settings\QuestionBuilder;
use App\Models\System\Audit;
use App\Models\System\Church;
use App\Models\User\Role;
use App\Models\User\Type;
use App\Models\User\User;
use App\Helpers\ChurchDatabaseProvisioner;
use App\Helpers\Payment\AibGatewayAdapter;
use App\Helpers\Payment\PaymentFinalizationService;
use App\Helpers\Payment\PaymentGatewayManager;
use App\Helpers\Payment\PaymentIntentService;
use App\Helpers\Payment\PaymentLinkService;
use App\Helpers\Payment\PaymentResult;
use App\Helpers\Payment\StripeGatewayAdapter;
use App\Models\Child\ChildReport;
use Firebase\JWT\JWT;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Monolog\Formatter\JsonFormatter;

class AuditSecurityFixesTest extends TestCase
{
    public function test_token_is_revoked_fails_closed_on_database_error(): void
    {
        $originalDefault = Config::get('database.default');
        Config::set('database.default', 'broken_test_conn');
        Config::set('database.connections.broken_test_conn', null);
        DB::purge('broken_test_conn');

        try {
            $this->assertTrue(Token::isRevoked('sample.jwt.token'));
        } finally {
            Config::set('database.default', $originalDefault);
            DB::purge('broken_test_conn');
        }
    }

    public function test_authenticate_external_rejects_token_without_expires_at(): void
    {
        $originalKey = config('app.jwt_key');
        Config::set('app.jwt_key', $originalKey ?: 'unit-test-jwt-secret-key-minimum-32b');

        try {
            $jwt = JWT::encode([
                'external_key' => 'encrypted-placeholder',
            ], config('app.jwt_key'), 'HS256');

            $request = Request::create('/api/external-form/form-data', 'POST');
            $request->headers->set('Authorization', 'Bearer '.$jwt);

            $middleware = new AuthenticateExternal;
            $response = $middleware->handle($request, fn () => response()->json(['ok' => true]));

            $this->assertSame(401, $response->getStatusCode());
            $this->assertSame('Link expired. Please get a new token.', $response->getData(true)['message'] ?? null);
        } finally {
            Config::set('app.jwt_key', $originalKey);
        }
    }

    public function test_church_model_hides_database_credentials(): void
    {
        $church = new Church([
            'name' => 'St Mary Parish',
            'slug' => 'st-mary',
            'db_host' => '10.0.0.5',
            'db_port' => 3306,
            'db_name' => 'tenant_db',
            'db_external_name' => 'tenant_ext',
            'db_username' => 'db_admin',
            'db_password' => 'super_secret',
        ]);

        $serialized = $church->toArray();

        $this->assertSame('St Mary Parish', $serialized['name']);
        $this->assertSame('st-mary', $serialized['slug']);
        foreach (['db_host', 'db_port', 'db_name', 'db_external_name', 'db_username', 'db_password'] as $secretKey) {
            $this->assertArrayNotHasKey($secretKey, $serialized);
        }
    }

    public function test_auth_and_audit_reference_canonical_user_model_and_json_formatter(): void
    {
        $this->assertSame(User::class, config('auth.providers.users.model'));
        $this->assertTrue(class_exists(config('auth.providers.users.model')));
        $this->assertSame(JsonFormatter::class, config('logging.channels.json.formatter'));
    }

    public function test_email_jobs_generate_distinct_unique_ids_per_recipient_and_context(): void
    {
        $jobA1 = new SendMailJob(['email' => 'a@example.com', 'subject' => 'Hi', 'child_id' => 1]);
        $jobA2 = new SendMailJob(['email' => 'a@example.com', 'subject' => 'Hi', 'child_id' => 1]);
        $jobB = new SendMailJob(['email' => 'b@example.com', 'subject' => 'Hi', 'child_id' => 1]);

        $this->assertSame($jobA1->uniqueId(), $jobA2->uniqueId());
        $this->assertNotSame($jobA1->uniqueId(), $jobB->uniqueId());
    }

    public function test_audit_service_scopes_non_super_users_by_church(): void
    {
        $superUser = new class extends User
        {
            public function isSuperUser(): bool
            {
                return true;
            }
        };
        $parishUser = new class extends User
        {
            public function isSuperUser(): bool
            {
                return false;
            }
        };
        $parishUser->churches_id = 42;

        $orphanUser = new class extends User
        {
            public function isSuperUser(): bool
            {
                return false;
            }
        };

        $superRequest = Request::create('/api/admin/audit-log/index', 'POST');
        $superRequest->setUserResolver(fn () => $superUser);
        $superQuery = Audit::scopeToTenant(Audit::query(), $superRequest);
        $this->assertStringNotContainsString('1 = 0', $superQuery->toSql());
        $this->assertSame([], $superQuery->getBindings());

        $parishRequest = Request::create('/api/admin/audit-log/index', 'POST');
        $parishRequest->setUserResolver(fn () => $parishUser);
        $parishQuery = Audit::scopeToTenant(Audit::query(), $parishRequest);
        $this->assertStringContainsString('exists', strtolower($parishQuery->toSql()));
        $this->assertSame([42], $parishQuery->getBindings());

        $orphanRequest = Request::create('/api/admin/audit-log/index', 'POST');
        $orphanRequest->setUserResolver(fn () => $orphanUser);
        $orphanQuery = Audit::scopeToTenant(Audit::query(), $orphanRequest);
        $this->assertStringContainsString('1 = 0', $orphanQuery->toSql());
    }

    public function test_health_endpoint_supports_get_and_post_without_version_disclosure_and_sets_request_id(): void
    {
        $this->withInMemoryDb(function () {
            foreach (['GET', 'POST'] as $method) {
                $response = $this->json($method, '/api/health');
                $response->assertStatus(200);
                $payload = $response->json();

                $this->assertTrue($payload['success']);
                $this->assertSame('ok', $payload['status']);
                $this->assertArrayHasKey('database', $payload);
                $this->assertArrayHasKey('timestamp', $payload);
                $this->assertArrayNotHasKey('php', $payload);
                $this->assertArrayNotHasKey('laravel', $payload);

                $requestId = $response->headers->get('X-Request-ID');
                $this->assertNotEmpty($requestId);
                $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
                $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
            }

            $echoed = $this->withHeaders(['X-Request-ID' => 'trace-123_abc.01'])
                ->getJson('/api/health');
            $this->assertSame('trace-123_abc.01', $echoed->headers->get('X-Request-ID'));

            $sanitized = $this->withHeaders(['X-Request-ID' => "bad header\r\ninject"])
                ->getJson('/api/health');
            $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/i', (string) $sanitized->headers->get('X-Request-ID'));
        });

        $originalDefault = Config::get('database.default');
        Config::set('database.connections.sqlite_broken_test', [
            'driver' => 'sqlite',
            'database' => storage_path('framework/nonexistent_health_dir_xyz/missing.sqlite'),
            'prefix' => '',
        ]);
        Config::set('database.default', 'sqlite_broken_test');
        DB::purge('sqlite_broken_test');

        try {
            $degraded = $this->getJson('/api/health');
            $degraded->assertStatus(503)
                ->assertJsonPath('success', false)
                ->assertJsonPath('status', 'degraded')
                ->assertJsonPath('database', 'disconnected');
        } finally {
            Config::set('database.default', $originalDefault);
            DB::purge('sqlite_broken_test');
        }
    }

    public function test_sensitive_auth_routes_have_rate_limit_middleware(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($r) => $r->uri());

        $this->assertContains('throttle:refresh-token', $routes['api/admin/refresh']->gatherMiddleware());
        $this->assertContains('throttle:password-change', $routes['api/admin/change-own-password']->gatherMiddleware());
        $this->assertContains('throttle:password-change', $routes['api/admin/user/change-password']->gatherMiddleware());
    }

    public function test_authenticate_api_rejects_query_and_body_tokens(): void
    {
        $originalKey = config('app.jwt_key');
        Config::set('app.jwt_key', $originalKey ?: 'unit-test-jwt-secret-key-minimum-32b');

        try {
            $jwt = Token::encode([
                'user' => ['id' => 1, 'churches_id' => 1],
                'churches_id' => 1,
            ]);

            $middleware = new AuthenticateApi;

            $queryReq = Request::create('/api/admin/user/index?token='.urlencode($jwt), 'GET');
            $queryRes = $middleware->handle($queryReq, fn () => response()->json(['ok' => true]));
            $this->assertSame(401, $queryRes->getStatusCode());

            $bodyReq = Request::create('/api/admin/user/index', 'POST', ['token' => $jwt]);
            $bodyRes = $middleware->handle($bodyReq, fn () => response()->json(['ok' => true]));
            $this->assertSame(401, $bodyRes->getStatusCode());
        } finally {
            Config::set('app.jwt_key', $originalKey);
        }
    }

    private function withInMemoryDb(callable $callback): void
    {
        $originalDefault = Config::get('database.default');
        Config::set('database.connections.sqlite_audit_test', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        Config::set('database.default', 'sqlite_audit_test');
        DB::purge('sqlite_audit_test');

        try {
            $schema = Schema::connection('sqlite_audit_test');
            $schema->create('revoked_tokens', function (Blueprint $table) {
                $table->id();
                $table->string('token_hash', 64)->unique();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
            $schema->create('churches', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->nullable();
                $table->string('name')->nullable();
                $table->string('slug')->nullable();
                $table->string('status')->default('active');
                $table->boolean('is_request_own_cert')->default(false);
                $table->boolean('is_request_child_cert')->default(false);
                $table->softDeletes();
                $table->timestamps();
            });
            $schema->create('school_lists', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('churches_id')->nullable();
                $table->string('name')->nullable();
                $table->decimal('registration_fees', 8, 2)->default(0);
                $table->string('status')->default('active');
                $table->boolean('is_request_own_cert')->default(false);
                $table->boolean('is_request_child_cert')->default(false);
                $table->softDeletes();
                $table->timestamps();
            });
            $schema->create('users_roles', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->timestamps();
            });
            $schema->create('users_types', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->timestamps();
            });
            $schema->create('users_list', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->nullable();
                $table->unsignedBigInteger('churches_id')->nullable();
                $table->unsignedBigInteger('role_id')->nullable();
                $table->unsignedBigInteger('type_id')->nullable();
                $table->string('username')->nullable();
                $table->string('display_name')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->string('user_type')->nullable();
                $table->string('status')->default('active');
                $table->boolean('is_request_own_cert')->default(false);
                $table->boolean('is_request_child_cert')->default(false);
                $table->softDeletes();
                $table->timestamps();
            });
            $schema->create('children', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->nullable();
                $table->unsignedBigInteger('churches_id')->nullable();
                $table->string('candidate_first_name')->nullable();
                $table->string('candidate_last_name')->nullable();
                $table->date('date_of_birth')->nullable();
                $table->string('gender')->nullable();
                $table->text('special_needs')->nullable();
                $table->string('father_first_name')->nullable();
                $table->string('father_last_name')->nullable();
                $table->string('father_religion')->nullable();
                $table->string('mother_first_name')->nullable();
                $table->string('mother_last_name')->nullable();
                $table->string('mother_maiden_name')->nullable();
                $table->string('mother_religion')->nullable();
                $table->string('email_address')->nullable();
                $table->string('mobile_number')->nullable();
                $table->string('parent_email_type')->nullable();
                $table->string('street_address')->nullable();
                $table->string('address_line_2')->nullable();
                $table->string('city')->nullable();
                $table->string('state_region')->nullable();
                $table->string('county')->nullable();
                $table->string('eircode')->nullable();
                $table->string('country')->default('Ireland');
                $table->unsignedBigInteger('school_id')->nullable();
                $table->string('school_name')->nullable();
                $table->unsignedBigInteger('teacher_id')->nullable();
                $table->string('teacher_name')->nullable();
                $table->string('teacher_name_other')->nullable();
                $table->string('baptised_catholic')->nullable();
                $table->string('baptised_parish')->nullable();
                $table->string('baptised_parish_other')->nullable();
                $table->text('church_baptised_address')->nullable();
                $table->string('baptism_church_email')->nullable();
                $table->date('baptism_date')->nullable();
                $table->string('baptism_certificate_file')->nullable();
                $table->string('godfather_name')->nullable();
                $table->date('godfather_dob')->nullable();
                $table->string('godmother_name')->nullable();
                $table->date('godmother_dob')->nullable();
                $table->string('registration_type')->nullable();
                $table->string('parish')->nullable();
                $table->string('church_name')->nullable();
                $table->string('sacrament_type')->nullable();
                $table->unsignedBigInteger('registration_form_id')->nullable();
                $table->unsignedBigInteger('course_id')->nullable();
                $table->decimal('registration_fees', 10, 2)->default(0.00);
                $table->decimal('invoice_amount', 10, 2)->default(0.00);
                $table->string('payment_choice')->nullable();
                $table->string('parents_group')->nullable();
                $table->string('voluntary_contribution')->nullable();
                $table->string('share_contact_consent')->nullable();
                $table->boolean('is_privacy_agreed')->default(false);
                $table->boolean('commitment_agreed')->default(false);
                $table->text('signature')->nullable();
                $table->json('child_data')->nullable();
                $table->json('extra_attributes')->nullable();
                $table->string('status')->nullable();
                $table->string('email_type')->nullable();
                $table->string('idempotency_key')->nullable();
                $table->string('contribution_status')->nullable();
                $table->string('enrolment_form_status')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('payment_deadline_at')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->boolean('is_request_own_cert')->default(false);
                $table->boolean('is_request_child_cert')->default(false);
                $table->softDeletes();
                $table->timestamps();
            });
            $schema->create('receipts', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->nullable();
                $table->unsignedBigInteger('child_id')->nullable();
                $table->unsignedBigInteger('churches_id')->nullable();
                $table->string('email')->nullable();
                $table->decimal('amount', 8, 2)->default(0);
                $table->decimal('base_amount', 8, 2)->default(0);
                $table->decimal('service_charge', 8, 2)->default(0);
                $table->string('payment_type')->nullable();
                $table->string('status')->nullable();
                $table->string('payment_method')->nullable();
                $table->string('payment_gateway')->nullable();
                $table->string('gateway_reference')->nullable();
                $table->boolean('is_voluntary')->default(false);
                $table->timestamp('paid_at')->nullable();
                $table->unsignedBigInteger('payment_intent_id')->nullable();
                $table->unsignedBigInteger('created_user_id')->nullable();
                $table->unsignedBigInteger('updated_user_id')->nullable();
                $table->unsignedBigInteger('deleted_user_id')->nullable();
                $table->boolean('is_request_own_cert')->default(false);
                $table->boolean('is_request_child_cert')->default(false);
                $table->softDeletes();
                $table->timestamps();
            });
            $schema->create('payment_intents', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('child_id')->nullable();
                $table->string('unique_reference')->nullable();
                $table->string('status')->nullable();
                $table->decimal('amount', 8, 2)->default(0);
                $table->timestamps();
            });
            $schema->create('payment_verifications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('child_id')->nullable();
                $table->string('email')->nullable();
                $table->string('token')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
            $schema->create('configurations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('churches_id')->nullable();
                $table->string('type')->nullable();
                $table->string('percentage_amount')->nullable();
                $table->string('value')->nullable();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->boolean('is_request_own_cert')->default(false);
                $table->boolean('is_request_child_cert')->default(false);
                $table->softDeletes();
                $table->timestamps();
            });
            $schema->create('audits', function (Blueprint $table) {
                $table->id();
                $table->string('user_type')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('event');
                $table->string('auditable_type');
                $table->unsignedBigInteger('auditable_id');
                $table->text('old_values')->nullable();
                $table->text('new_values')->nullable();
                $table->text('url')->nullable();
                $table->string('ip_address')->nullable();
                $table->string('user_agent')->nullable();
                $table->string('tags')->nullable();
                $table->timestamps();
            });

            $callback();
        } finally {
            Config::set('database.default', $originalDefault);
            DB::purge('sqlite_audit_test');
        }
    }

    public function test_public_and_web_pdf_routes_require_valid_signatures(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($r) => $r->uri());

        foreach ([
            'api/public/child/{uuid}/pdf',
            'api/public/receipt/{uuid}/pdf',
            'register/{child}/pdf',
            'register/pdf',
        ] as $uri) {
            $this->assertContains('signed', $routes[$uri]->gatherMiddleware(), "Expected signed middleware on {$uri}");
        }

        $missingUuid = '00000000-0000-4000-8000-000000000001';

        $this->getJson("/api/public/child/{$missingUuid}/pdf")->assertStatus(403);
        $this->getJson("/api/public/receipt/{$missingUuid}/pdf")->assertStatus(403);

        $this->withInMemoryDb(function () use ($missingUuid) {
            $signedUrl = URL::temporarySignedRoute('public.child.pdf', now()->addMinutes(5), ['uuid' => $missingUuid]);
            $this->get($signedUrl)->assertStatus(404);

            $tamperedUrl = preg_replace('/signature=([0-9a-f]+)/i', 'signature=0000000000000000', $signedUrl);
            $this->get((string) $tamperedUrl)->assertStatus(403);
        });
    }

    public function test_continuation_token_and_public_child_lookup_enforce_scope(): void
    {
        $originalKey = config('app.jwt_key');
        Config::set('app.jwt_key', $originalKey ?: 'unit-test-jwt-secret-key-minimum-32b');

        try {
            $this->withInMemoryDb(function () {
                $uuidA = '00000000-0000-4000-8000-000000000010';
                $uuidB = '00000000-0000-4000-8000-000000000020';

                $continuationToken = Token::encodeContinuation($uuidA);
                $adminPurposeToken = Token::encode(['purpose' => 'admin', 'child_uuid' => $uuidA]);

                $this->assertSame($uuidA, Token::verifyContinuation($continuationToken, $uuidA));
                $this->assertSame($uuidA, Token::verifyContinuation($continuationToken, null));
                $this->assertNull(Token::verifyContinuation($continuationToken, $uuidB));
                $this->assertNull(Token::verifyContinuation($adminPurposeToken, $uuidA));

                $this->getJson("/api/public/child/{$uuidA}")->assertStatus(401);
                $this->postJson('/api/public/child-by-uuid', ['uuid' => $uuidA])->assertStatus(401);
                $this->postJson('/api/public/child-by-uuid', [
                    'uuid' => $uuidB,
                    'token' => $continuationToken,
                ])->assertStatus(401);

                DB::connection('sqlite_audit_test')->table('children')->insert([
                    'uuid' => $uuidA,
                    'churches_id' => 1,
                    'status' => 'Submitted',
                    'sacrament_type' => 'Confirmation',
                    'child_data' => json_encode(['candidate_first_name' => 'Aoife', 'notes' => 'secret internal note']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->postJson('/api/public/child-by-uuid', ['token' => $continuationToken])
                    ->assertStatus(200)
                    ->assertJsonPath('child.uuid', $uuidA)
                    ->assertJsonPath('child.child_data.candidate_first_name', 'Aoife')
                    ->assertJsonMissing(['notes' => 'secret internal note']);
            });
        } finally {
            Config::set('app.jwt_key', $originalKey);
        }
    }

    public function test_public_registration_and_baptism_reject_unauthorized_updates_and_duplicates(): void
    {
        $originalKey = config('app.jwt_key');
        Config::set('app.jwt_key', $originalKey ?: 'unit-test-jwt-secret-key-minimum-32b');

        try {
            $this->withInMemoryDb(function () {
                $uuidA = '00000000-0000-4000-8000-000000000030';

                $this->postJson('/api/public/child/store', [
                    'uuid' => $uuidA,
                    'child_data' => ['candidate_first_name' => 'Jane', 'candidate_last_name' => 'Doe'],
                ])->assertStatus(401);

                Child::create([
                    'uuid' => $uuidA,
                    'churches_id' => 1,
                    'sacrament_type' => 'First Holy Communion',
                    'candidate_first_name' => 'Jane',
                    'candidate_last_name' => 'Doe',
                    'date_of_birth' => '2018-01-01',
                    'status' => 'APPROVED',
                ]);

                $this->postJson('/api/public/child/store', [
                    'child_data' => ['candidate_first_name' => 'Jane', 'candidate_last_name' => 'Doe', 'date_of_birth' => '2018-01-01'],
                ])
                    ->assertStatus(409)
                    ->assertJson(['success' => false, 'duplicate' => true]);

                $unauthBaptism = Child::storeBaptismRegistration(['candidate_first_name' => 'Jane'], $uuidA, null);
                $this->assertFalse($unauthBaptism['success']);
                $this->assertSame(401, $unauthBaptism['status_code']);

                Child::create([
                    'uuid' => (string) Str::uuid(),
                    'churches_id' => 1,
                    'sacrament_type' => 'Baptism',
                    'candidate_first_name' => 'Jane',
                    'candidate_last_name' => 'Doe',
                    'date_of_birth' => '2018-01-01',
                    'status' => 'APPROVED',
                ]);

                $dupBaptism = Child::storeBaptismRegistration(['candidate_first_name' => 'Jane', 'candidate_last_name' => 'Doe', 'date_of_birth' => '2018-01-01']);
                $this->assertFalse($dupBaptism['success']);
                $this->assertTrue($dupBaptism['duplicate']);
                $this->assertSame(409, $dupBaptism['status_code']);
            });
        } finally {
            Config::set('app.jwt_key', $originalKey);
        }
    }

    public function test_semantic_error_status_codes_replace_203(): void
    {
        $this->withInMemoryDb(function () {
            $this->postJson('/api/admin/login', [
                'username' => 'nonexistent-audit-user@example.test',
                'password' => 'wrong-password-123',
            ])->assertStatus(401);
        });
    }

    public function test_audit_config_custom_driver_and_authenticate_api_sets_auth_user(): void
    {
        $this->assertSame(CustomAuditLog::class, config('audit.driver'));
        $this->assertContains('web', config('audit.user.guards'));
        $this->assertContains('api', config('audit.user.guards'));

        $originalKey = config('app.jwt_key');
        Config::set('app.jwt_key', $originalKey ?: 'unit-test-jwt-secret-key-minimum-32b');

        try {
            $this->withInMemoryDb(function () {
                $role = Role::create(['name' => 'super_user']);
                $type = Type::create(['name' => 'Administrator']);
                $church = Church::create(['name' => 'St. Audit Parish', 'slug' => 'st-audit', 'status' => 'active']);

                $user = User::create([
                    'churches_id' => $church->id,
                    'role_id' => $role->id,
                    'type_id' => $type->id,
                    'username' => 'auditor@example.test',
                    'display_name' => 'Auditor',
                    'email' => 'auditor@example.test',
                    'status' => 'active',
                ]);

                $jwt = Token::encode([
                    'user' => ['id' => $user->id, 'churches_id' => $church->id],
                    'churches_id' => $church->id,
                ]);

                $request = Request::create('/api/admin/user/index', 'POST', [], [], [], [
                    'HTTP_AUTHORIZATION' => 'Bearer '.$jwt,
                ]);

                $middleware = new AuthenticateApi;
                $res = $middleware->handle($request, function () {
                    $this->assertNotNull(Auth::user());

                    return response()->json(['ok' => true]);
                });

                $this->assertSame(200, $res->getStatusCode());
                $this->assertSame($user->id, Auth::id());

                $driver = new CustomAuditLog;
                $mockAuditable = $this->createMock(\OwenIt\Auditing\Contracts\Auditable::class);
                $mockAuditable->method('toAudit')->willReturn([
                    'old_values' => [],
                    'new_values' => [],
                ]);
                $this->assertNull($driver->audit($mockAuditable));
            });
        } finally {
            Auth::forgetGuards();
            Config::set('app.jwt_key', $originalKey);
        }
    }

    public function test_non_debug_api_exception_envelope_and_submitted_list_action_do_not_leak_errors(): void
    {
        $originalDebug = config('app.debug');
        Config::set('app.debug', false);

        Route::middleware('api')->get('/api/_test/boom', function () {
            throw new \RuntimeException('SQLSTATE[42S22]: secret internal column leak');
        });

        try {
            $res = $this->getJson('/api/_test/boom');
            $res->assertStatus(500)
                ->assertJson([
                    'success' => false,
                    'data' => null,
                    'message' => 'Internal server error.',
                ]);
            $this->assertStringNotContainsString('SQLSTATE', (string) $res->getContent());
        } finally {
            Config::set('app.debug', $originalDebug);
        }

        $sqlService = new class {
            public function performAction($r) {
                throw new \RuntimeException('SQLSTATE[HY000]: secret db detail');
            }
        };
        $controller = new SubmittedListController($sqlService);
        $sqlResponse = $controller->action(new ActionRequest);
        $this->assertSame(500, $sqlResponse->getStatusCode());
        $this->assertSame('Internal server error.', $sqlResponse->getData(true)['message']);
        $this->assertStringNotContainsString('SQLSTATE', $sqlResponse->getContent());

        $domainService = new class {
            public function performAction($r) {
                throw new \DomainException('Cannot approve from status: COMPLETED');
            }
        };
        $domainResponse = (new SubmittedListController($domainService))->action(new ActionRequest);
        $this->assertSame(422, $domainResponse->getStatusCode());
        $this->assertSame('Cannot approve from status: COMPLETED', $domainResponse->getData(true)['message']);
    }

    public function test_no_direct_env_calls_outside_config_directory(): void
    {
        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $this->assertDoesNotMatchRegularExpression(
                '/\benv\s*\(/',
                File::get($file->getPathname()),
                'Unexpected direct env() call in '.$file->getPathname()
            );
        }
    }

    public function test_church_database_provisioner_rejects_unsafe_identifiers(): void
    {
        $provisioner = new ChurchDatabaseProvisioner;

        $maliciousChurch = new Church;
        $maliciousChurch->db_name = 'db_church_v1`; DROP TABLE users_list;--';

        $this->expectException(\InvalidArgumentException::class);
        $provisioner->dropTenantDatabase($maliciousChurch);
    }

    public function test_observers_defer_outbound_events_until_transaction_commits(): void
    {
        $this->withInMemoryDb(function () {
            Event::fake([ChildStatusChanged::class, ReceiptIssued::class]);

            DB::beginTransaction();
            $child = Child::create([
                'uuid' => (string) Str::uuid(),
                'churches_id' => 1,
                'status' => 'NOT_SENT',
                'child_data' => [
                    'candidate_first_name' => 'Grace',
                    'candidate_surname' => 'Kelly',
                    'email_address' => 'parent@example.test',
                    'payment_choice' => 'Pay Later',
                ],
                'contribution_status' => 'scheduled',
            ]);

            Receipt::create([
                'uuid' => (string) Str::uuid(),
                'child_id' => $child->id,
                'email' => 'parent@example.test',
                'amount' => 30.00,
                'base_amount' => 30.00,
                'service_charge' => 0.00,
                'payment_type' => 'voluntary_contribution',
                'status' => 'completed',
                'payment_method' => 'Stripe',
            ]);

            Event::assertNotDispatched(ChildStatusChanged::class);
            Event::assertNotDispatched(ReceiptIssued::class);

            DB::commit();

            Event::assertDispatched(ChildStatusChanged::class);
            Event::assertDispatched(ReceiptIssued::class);
        });
    }

    public function test_payment_resolve_redacts_pii_and_withholds_token_on_bare_uuid(): void
    {
        $originalKey = config('app.jwt_key');
        Config::set('app.jwt_key', $originalKey ?: 'unit-test-jwt-secret-key-minimum-32b');

        try {
            $this->withInMemoryDb(function () {
                Event::fake([ChildStatusChanged::class]);

                $uuid = (string) Str::uuid();
                $child = Child::create([
                    'uuid' => $uuid,
                    'churches_id' => 1,
                    'status' => 'COMPLETED',
                    'completed_at' => now(),
                    'child_data' => [
                        'candidate_first_name' => 'Liam',
                        'candidate_surname' => 'Byrne',
                        'father_first_name' => 'John',
                        'father_last_name' => 'Byrne',
                        'email_address' => 'secret-parent@example.test',
                        'sacrament_type' => 'First Holy Communion',
                    ],
                ]);

                // Unverified bare UUID lookup (either in uuid or token field) must not leak email or mint payment_token
                $bareUuidRes = $this->postJson('/api/public/payment/resolve', ['uuid' => $uuid]);
                $bareUuidRes->assertStatus(200)
                    ->assertJsonPath('success', true)
                    ->assertJsonPath('requires_verification', true)
                    ->assertJsonPath('child.email', null)
                    ->assertJsonPath('child.parent_name', null)
                    ->assertJsonPath('token', null)
                    ->assertJsonPath('payment_token', null);

                $smuggledUuidRes = $this->postJson('/api/public/payment/resolve', ['token' => $uuid]);
                $smuggledUuidRes->assertStatus(200)
                    ->assertJsonPath('requires_verification', true)
                    ->assertJsonPath('child.email', null)
                    ->assertJsonPath('token', null);

                // Verified encrypted payment link token grants full context and payment_token
                $verifiedToken = app(PaymentLinkService::class)->generateToken($child->id, 1);
                $verifiedRes = $this->postJson('/api/public/payment/resolve', ['token' => $verifiedToken]);
                $verifiedRes->assertStatus(200)
                    ->assertJsonPath('requires_verification', false)
                    ->assertJsonPath('child.email', 'secret-parent@example.test')
                    ->assertJsonPath('child.parent_name', 'John Byrne');
                $this->assertNotEmpty($verifiedRes->json('payment_token'));
            });
        } finally {
            Config::set('app.jwt_key', $originalKey);
        }
    }

    public function test_rate_limits_and_api_response_202_and_500_defaults(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($r) => $r->uri());

        $this->assertContains('throttle:payment-resolve', $routes['api/public/payment/resolve']->gatherMiddleware());
        $this->assertContains('throttle:public-api', $routes['api/public/baptism/store']->gatherMiddleware());
        $this->assertContains('throttle:webhook', $routes['api/public/payment/webhook']->gatherMiddleware());
        $this->assertContains('throttle:webhook', $routes['api/public/payment/aib/notification']->gatherMiddleware());
        $this->assertContains('throttle:public-api', $routes['api/external/token']->gatherMiddleware());
        $this->assertContains('throttle:public-api', $routes['api/external/form/store']->gatherMiddleware());

        $accepted = ApiResponse::send(202, ['queued' => true], 'Accepted.');
        $this->assertSame(202, $accepted->getStatusCode());
        $this->assertTrue($accepted->getData(true)['success']);

        $serverError = ApiResponse::send(500);
        $this->assertSame(500, $serverError->getStatusCode());
        $this->assertFalse($serverError->getData(true)['success']);
        $this->assertSame('Internal server error.', $serverError->getData(true)['message']);

        // Auth/RBAC middlewares return unified {success, data, message} envelope
        $unauth = (new AuthenticateApi)->handle(Request::create('/api/admin/user/index', 'POST'), fn () => response()->json(['ok' => true]));
        $this->assertSame(401, $unauth->getStatusCode());
        $unauthData = $unauth->getData(true);
        $this->assertFalse($unauthData['success']);
        $this->assertArrayHasKey('data', $unauthData);
        $this->assertNull($unauthData['data']);
    }

    public function test_church_controller_store_rolls_back_church_when_db_provisioning_fails(): void
    {
        $this->withInMemoryDb(function () {
            $superUser = new class extends User
            {
                public function isSuperUser(): bool
                {
                    return true;
                }
            };
            $superUser->id = 1;

            // Default connection is sqlite_audit_test, which does not support CREATE DATABASE DDL,
            // forcing ChurchDatabaseProvisioner::createTenantDatabases to throw during store().
            $request = Request::create('/api/admin/church/store', 'POST', [
                'name' => 'Rollback Parish',
            ]);
            $request->setUserResolver(fn () => $superUser);

            $res = (new \App\Http\Controllers\Admin\ChurchController)->store($request);

            $this->assertSame(500, $res->getStatusCode());
            $this->assertFalse($res->getData(true)['success']);
            $this->assertNull(Church::where('name', 'Rollback Parish')->first());
        });
    }

    public function test_cors_excludes_hardcoded_lan_ip_and_resolve_tenant_uses_api_envelope(): void
    {
        $this->assertNotContains('http://192.168.29.151:3000', config('cors.allowed_origins', []));

        $middleware = new ResolveTenant;

        $unauthRes = $middleware->handle(Request::create('/api/admin/user/index', 'POST'), fn () => response()->json(['ok' => true]));
        $this->assertSame(401, $unauthRes->getStatusCode());
        $unauthJson = $unauthRes->getData(true);
        $this->assertFalse($unauthJson['success']);
        $this->assertArrayHasKey('data', $unauthJson);
        $this->assertNull($unauthJson['data']);
        $this->assertSame('Authentication required.', $unauthJson['message']);

        $this->withInMemoryDb(function () use ($middleware) {
            $role = Role::create(['name' => 'parish_admin']);
            $churchA = Church::create(['name' => 'Church A', 'slug' => 'church-a', 'status' => 'active']);
            $churchB = Church::create(['name' => 'Church B', 'slug' => 'church-b', 'status' => 'active']);
            $user = User::create([
                'churches_id' => $churchA->id,
                'role_id' => $role->id,
                'username' => 'parish@example.test',
                'email' => 'parish@example.test',
                'status' => 'active',
            ]);

            $req = Request::create('/api/admin/user/index', 'POST');
            $req->setUserResolver(fn () => $user);
            $req->attributes->set('churches_id', $churchB->id);

            $forbiddenRes = $middleware->handle($req, fn () => response()->json(['ok' => true]));
            $this->assertSame(403, $forbiddenRes->getStatusCode());
            $forbiddenJson = $forbiddenRes->getData(true);
            $this->assertFalse($forbiddenJson['success']);
            $this->assertNull($forbiddenJson['data']);
            $this->assertSame('You do not have access to this church.', $forbiddenJson['message']);
        });
    }

    public function test_lookup_and_admin_routes_have_throttle_and_irish_translations_work(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($r) => $r->uri());

        foreach ([
            'api/public/lookup/schools',
            'api/public/lookup/form-options',
            'api/public/lookup/form-config',
        ] as $lookupUri) {
            $this->assertContains('throttle:public-api', $routes[$lookupUri]->gatherMiddleware());
        }

        foreach ([
            'api/admin/user/index',
            'api/admin/external-form/config',
        ] as $adminUri) {
            $this->assertContains('throttle:api', $routes[$adminUri]->gatherMiddleware());
        }

        $origLocale = app()->getLocale();
        try {
            app()->setLocale('ga');
            $res = ApiResponse::send(403, null, 'You do not have access to this church.');
            $this->assertSame('Níl rochtain agat ar an eaglais seo.', $res->getData(true)['message']);
        } finally {
            app()->setLocale($origLocale);
        }
    }

    public function test_user_is_auditable_and_password_rotation_invalidates_prior_jwts(): void
    {
        $originalKey = config('app.jwt_key');
        Config::set('app.jwt_key', $originalKey ?: 'unit-test-jwt-secret-key-minimum-32b');

        try {
            $userModel = new User;
            $this->assertInstanceOf(\OwenIt\Auditing\Contracts\Auditable::class, $userModel);
            $this->assertContains('password', $userModel->getAuditExclude());
            $this->assertContains('remember_token', $userModel->getAuditExclude());

            $this->withInMemoryDb(function () {
                Schema::connection('sqlite_audit_test')->table('users_list', function (Blueprint $table) {
                    $table->timestamp('password_changed_at')->nullable();
                    $table->unsignedBigInteger('created_user_id')->nullable();
                    $table->unsignedBigInteger('updated_user_id')->nullable();
                });

                $role = Role::create(['name' => 'super_user']);
                $type = Type::create(['name' => 'Administrator']);
                $church = Church::create(['name' => 'St. Rotate Parish', 'slug' => 'st-rotate', 'status' => 'active']);

                $user = User::create([
                    'churches_id' => $church->id,
                    'role_id' => $role->id,
                    'type_id' => $type->id,
                    'username' => 'rotate@example.test',
                    'display_name' => 'Rotate User',
                    'email' => 'rotate@example.test',
                    'password' => Hash::make('OldSecret!123'),
                    'status' => 'active',
                ]);

                $oldJwt = JWT::encode([
                    'user' => ['id' => $user->id, 'churches_id' => $church->id],
                    'churches_id' => $church->id,
                    'iat' => time() - 30,
                    'expires_at' => time() + 3600,
                ], config('app.jwt_key'), 'HS256');

                $user->rotatePassword('NewSecret!456');
                $this->assertTrue(Hash::check('NewSecret!456', $user->password));
                $this->assertNotNull($user->password_changed_at);

                $middleware = new AuthenticateApi;

                $oldReq = Request::create('/api/admin/user/index', 'POST', [], [], [], [
                    'HTTP_AUTHORIZATION' => 'Bearer '.$oldJwt,
                ]);
                $oldRes = $middleware->handle($oldReq, fn () => response()->json(['ok' => true]));
                $this->assertSame(401, $oldRes->getStatusCode());

                $freshJwt = Token::encode([
                    'user' => ['id' => $user->id, 'churches_id' => $church->id],
                    'churches_id' => $church->id,
                ]);
                $freshReq = Request::create('/api/admin/user/index', 'POST', [], [], [], [
                    'HTTP_AUTHORIZATION' => 'Bearer '.$freshJwt,
                ]);
                $freshRes = $middleware->handle($freshReq, fn () => response()->json(['ok' => true]));
                $this->assertSame(200, $freshRes->getStatusCode());
            });
        } finally {
            Auth::forgetGuards();
            Config::set('app.jwt_key', $originalKey);
        }
    }

    public function test_provisioner_schema_uses_tenant_db_scope_and_service_methods_moved(): void
    {
        $provisionerSrc = File::get(app_path('Helpers/ChurchDatabaseProvisioner.php'));
        $this->assertStringContainsString('teacher_school_mapping', $provisionerSrc);
        $this->assertStringContainsString('teacher_list_id', $provisionerSrc);
        $this->assertStringContainsString('show_payment_choice', $provisionerSrc);
        $this->assertStringContainsString('parent_church_id', $provisionerSrc);
        $this->assertStringNotContainsString('form_option_masters', $provisionerSrc);
        $this->assertStringNotContainsString('form_option_values', $provisionerSrc);

        $this->assertFalse(method_exists(PaymentController::class, 'createPaymentToken'));
        $this->assertFalse(method_exists(PaymentController::class, 'getChildPaymentStatus'));
        $this->assertFalse(method_exists(BaptismRegistrationController::class, 'show'));

        $this->assertStringNotContainsString('getTraceAsString()', File::get(app_path('Http/Controllers/Public/PaymentController.php')));
        $this->assertStringNotContainsString('getTraceAsString()', File::get(app_path('Jobs/Email/SendMailJob.php')));

        $regRules = (new PublicRegistrationRequest)->rules();
        $this->assertArrayHasKey('child_data.mobile_number', $regRules);
        $this->assertArrayHasKey('child_data.moile_no', $regRules);

        request()->attributes->set('churches_id', 77);
        request()->attributes->set('use_tenant_db', false);
        try {
            $scopedSql = FormOptionMaster::query()->toSql();
            $this->assertStringContainsString('churches_id', $scopedSql);
            $unscopedSql = FormOptionMaster::withoutChurchScope()->toSql();
            $this->assertStringNotContainsString('`teacher_school_mapping`.`churches_id` =', $unscopedSql);
        } finally {
            request()->attributes->remove('churches_id');
            request()->attributes->remove('use_tenant_db');
        }
    }

    public function test_bulk_archive_rollback_child_store_error_propagation_external_downgrade_and_payment_auth(): void
    {
        $this->withInMemoryDb(function () {
            Schema::connection('sqlite_audit_test')->table('children', function (Blueprint $table) {
                $table->boolean('is_archived')->default(false);
                $table->unsignedBigInteger('updated_user_id')->nullable();
            });
            Schema::connection('sqlite_audit_test')->create('external_forms', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('child_id');
                $table->json('form_data')->nullable();
                $table->integer('status')->default(1);
                $table->boolean('email_verified')->default(false);
                $table->timestamp('email_verified_at')->nullable();
                $table->integer('version')->default(1);
                $table->timestamps();
            });
            Schema::connection('sqlite_audit_test')->create('question_builders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('churches_id')->nullable();
                $table->string('name')->nullable();
                $table->string('name_in_irish')->nullable();
                $table->string('status')->default('active');
                $table->json('questionnaires')->nullable();
                $table->boolean('is_request_own_cert')->default(false);
                $table->boolean('is_request_child_cert')->default(false);
                $table->softDeletes();
                $table->timestamps();
            });

            // 1. SubmittedListService::bulkArchive rolls back all updates on failure
            $uuid1 = (string) Str::uuid();
            $uuid2 = (string) Str::uuid();
            DB::connection('sqlite_audit_test')->table('children')->insert([
                ['uuid' => $uuid1, 'churches_id' => 1, 'status' => 'SUBMITTED', 'is_archived' => false, 'created_at' => now(), 'updated_at' => now()],
                ['uuid' => $uuid2, 'churches_id' => 1, 'status' => 'SUBMITTED', 'is_archived' => false, 'created_at' => now(), 'updated_at' => now()],
            ]);

            $saveCount = 0;
            SubmittedList::saving(function () use (&$saveCount) {
                $saveCount++;
                if ($saveCount === 2) {
                    throw new \RuntimeException('Simulated failure on second archive');
                }
            });

            try {
                $ok = SubmittedList::bulkArchive((object) ['ids' => [$uuid1, $uuid2]]);
                $this->assertNull($ok);
                $this->assertFalse((bool) DB::connection('sqlite_audit_test')->table('children')->where('uuid', $uuid1)->value('is_archived'));
            } finally {
                SubmittedList::flushEventListeners();
            }

            // 2. Child::store propagates non-validation errors so controller returns 500, not 404
            Child::saving(function () {
                throw new \RuntimeException('Simulated DB constraint failure');
            });
            try {
                $storeReq = AdminChildStoreRequest::create('/api/admin/child/store', 'POST', [
                    'data' => ['candidate_first_name' => 'Test'],
                ]);
                $storeRes = (new ChildController)->store($storeReq);
                $this->assertSame(500, $storeRes->getStatusCode());
            } finally {
                Child::flushEventListeners();
            }

            // 3. QuestionBuilderController::preview delegates to QuestionBuilder
            $qb = QuestionBuilder::create([
                'name' => 'Test QB',
                'status' => 'active',
                'questionnaires' => [['key' => 'q1', 'label' => 'Question 1']],
            ]);
            $qbRes = (new QuestionBuilderController)
                ->preview(Request::create('/api/admin/question-builder/preview', 'POST', ['id' => $qb->id]));
            $this->assertSame(200, $qbRes->getStatusCode());
            $this->assertSame('q1', $qbRes->getData(true)['data'][0]['key']);

            // 4. ExternalFormController::store blocks status=3 -> status=2 draft downgrade
            $origExternal = Config::get('database.connections.mysql_external');
            Config::set('database.connections.mysql_external', Config::get('database.connections.sqlite_audit_test'));
            DB::purge('mysql_external');
            $sqlitePdo = DB::connection('sqlite_audit_test')->getPdo();
            DB::connection('mysql_external')->setPdo($sqlitePdo)->setReadPdo($sqlitePdo);
            try {
                $extChild = Child::create([
                    'uuid' => (string) Str::uuid(),
                    'churches_id' => 1,
                    'status' => 'SENT',
                    'child_data' => ['candidate_first_name' => 'Aoife', 'email_address' => 'parent@example.test'],
                ]);
                $extForm = ExternalForm::create([
                    'child_id' => $extChild->id,
                    'status' => 3,
                    'form_data' => ['foo' => 'bar'],
                    'version' => 1,
                ]);

                $extReq = Request::create('/api/external/form/store', 'POST', [
                    'form_data' => ['foo' => 'downgraded'],
                    'status' => 2,
                ]);
                $extReq->merge(['external_details' => ['child_id' => $extChild->id, 'external_form_id' => $extForm->id]]);
                $extRes = app(ExternalFormController::class)->store($extReq);
                $this->assertSame(409, $extRes->getStatusCode());
                $this->assertSame(3, (int) $extForm->fresh()->status);

                // 5. PaymentController authorizes bank_transfer & rejects mismatched token/email
                $bankReq = Request::create('/api/public/payment/create-session', 'POST', [
                    'child_id' => $extChild->id,
                    'email' => 'attacker@example.test',
                    'parent_name' => 'Attacker',
                    'payment_method' => 'bank_transfer',
                ]);
                $bankRes = app(PaymentController::class)->createCheckoutSession($bankReq);
                $this->assertSame(422, $bankRes->getStatusCode());

                $otherToken = app(PaymentLinkService::class)->generateToken($extChild->id + 999, 1);
                $badTokenReq = Request::create('/api/public/payment/create-intent', 'POST', [
                    'child_id' => $extChild->id,
                    'email' => 'parent@example.test',
                    'parent_name' => 'Parent',
                    'payment_method' => 'card',
                    'payment_token' => $otherToken,
                ]);
                $badTokenRes = app(PaymentController::class)->createPaymentIntent($badTokenReq);
                $this->assertSame(403, $badTokenRes->getStatusCode());
            } finally {
                Config::set('database.connections.mysql_external', $origExternal);
                DB::purge('mysql_external');
            }
        });
    }

    public function test_payment_finalization_retries_db_errors_single_receipt_event_and_aib_error_handling(): void
    {
        $this->withInMemoryDb(function () {
            Schema::connection('sqlite_audit_test')->table('payment_intents', function (Blueprint $table) {
                $table->unsignedBigInteger('churches_id')->nullable();
                $table->string('gateway')->default('stripe');
                $table->string('gateway_transaction_id')->nullable();
                $table->decimal('expected_amount', 8, 2)->default(0);
                $table->string('currency')->default('EUR');
                $table->decimal('service_charge', 8, 2)->default(0);
                $table->json('metadata')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->json('gateway_response')->nullable();
            });
            Schema::connection('sqlite_audit_test')->table('receipts', function (Blueprint $table) {
                $table->string('contribution_token')->nullable();
                $table->text('notes')->nullable();
            });

            $child = Child::create([
                'uuid' => (string) Str::uuid(),
                'churches_id' => 1,
                'status' => 'COMPLETED',
                'sacrament_type' => 'Confirmation',
                'child_data' => [
                    'candidate_first_name' => 'Aoife',
                    'candidate_surname' => 'Murphy',
                    'email_address' => 'parent@example.test',
                ],
                'contribution_status' => 'scheduled',
            ]);

            $intent = PaymentIntent::create([
                'churches_id' => 1,
                'child_id' => $child->id,
                'unique_reference' => 'ref-'.Str::uuid(),
                'gateway' => 'stripe',
                'gateway_transaction_id' => 'pi_test_1',
                'expected_amount' => 45.00,
                'currency' => 'EUR',
                'status' => 'pending',
                'metadata' => ['email' => 'parent@example.test', 'payment_method' => 'card'],
            ]);

            // 1. Finalization dispatches ReceiptIssued only once (via ReceiptObserver::afterCommit)
            Event::fake([ReceiptIssued::class, ChildStatusChanged::class]);
            $finalizer = app(PaymentFinalizationService::class);
            $result = PaymentResult::approved('pi_test_1', 45.00, 'EUR', ['id' => 'pi_test_1']);
            $finalRes = $finalizer->finalize($result, $intent->unique_reference);
            $this->assertTrue($finalRes->isSuccess());
            Event::assertDispatchedTimes(ReceiptIssued::class, 1);

            // 2. Transient QueryException inside finalize() is rethrown for webhook retry (HTTP 500)
            $intent2 = PaymentIntent::create([
                'churches_id' => 1,
                'child_id' => $child->id,
                'unique_reference' => 'ref-'.Str::uuid(),
                'gateway' => 'stripe',
                'gateway_transaction_id' => 'pi_test_2',
                'expected_amount' => 45.00,
                'currency' => 'EUR',
                'status' => 'pending',
            ]);
            $queryEx = new QueryException('sqlite_audit_test', 'insert into receipts', [], new \RuntimeException('DB gone away'));
            Receipt::creating(function () use ($queryEx) {
                throw $queryEx;
            });
            try {
                $rethrown = false;
                try {
                    $finalizer->finalize(PaymentResult::approved('pi_test_2', 45.00, 'EUR'), $intent2->unique_reference);
                } catch (QueryException $caught) {
                    $rethrown = true;
                }
                $this->assertTrue($rethrown);
            } finally {
                Receipt::flushEventListeners();
            }

            // 3. handleAibNotification returns 500 on QueryException and 200 on non-retriable failures
            $aibAdapter = $this->createMock(AibGatewayAdapter::class);
            $aibAdapter->method('verifyCallback')->willReturn(true);
            $aibAdapter->method('normalizeCallback')->willReturn(PaymentResult::approved('ipg_1', 45.00, 'EUR'));
            $gatewayManager = $this->createMock(PaymentGatewayManager::class);
            $gatewayManager->method('driver')->willReturn($aibAdapter);
            $dbFailingFinalizer = $this->createMock(PaymentFinalizationService::class);
            $dbFailingFinalizer->method('finalize')->willThrowException($queryEx);

            $ctrl500 = new PaymentController(
                $this->createMock(StripeGatewayAdapter::class),
                $this->createMock(PaymentIntentService::class),
                $dbFailingFinalizer,
                app(PaymentLinkService::class),
                $gatewayManager
            );
            $aib500Res = $ctrl500->handleAibNotification(Request::create('/api/public/payment/aib/notification', 'POST', ['oid' => $intent2->unique_reference]));
            $this->assertSame(500, $aib500Res->getStatusCode());

            $badAdapter = $this->createMock(AibGatewayAdapter::class);
            $badAdapter->method('verifyCallback')->willReturn(true);
            $badAdapter->method('normalizeCallback')->willThrowException(new \RuntimeException('Invalid signature'));
            $badManager = $this->createMock(PaymentGatewayManager::class);
            $badManager->method('driver')->willReturn($badAdapter);
            $ctrl200 = new PaymentController(
                $this->createMock(StripeGatewayAdapter::class),
                $this->createMock(PaymentIntentService::class),
                $this->createMock(PaymentFinalizationService::class),
                app(PaymentLinkService::class),
                $badManager
            );
            $aib200Res = $ctrl200->handleAibNotification(Request::create('/api/public/payment/aib/notification', 'POST'));
            $this->assertSame(200, $aib200Res->getStatusCode());

            // 4. createPaymentIntent resolves sacrament_type from child record without undefined $childData
            $originalKey = config('app.jwt_key');
            $originalStripeSecret = config('services.stripe.secret');
            Config::set('app.jwt_key', $originalKey ?: 'unit-test-jwt-secret-key-minimum-32b');
            Config::set('services.stripe.secret', 'sk_test_mock_secret');
            \Stripe\Stripe::setApiKey('sk_test_mock_secret');
            $capturedStripeParams = [];
            \Stripe\ApiRequestor::setHttpClient(new class($capturedStripeParams) implements \Stripe\HttpClient\ClientInterface
            {
                public function __construct(private array &$captured) {}

                public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
                {
                    $this->captured = $params;

                    return [json_encode([
                        'id' => 'pi_test_cs',
                        'object' => 'payment_intent',
                        'client_secret' => 'cs_test_1',
                    ]), 200, []];
                }
            });
            try {
                $mockIntent = new PaymentIntent([
                    'churches_id' => 1,
                    'child_id' => $child->id,
                    'unique_reference' => 'ref-intent-cs',
                    'expected_amount' => 45.00,
                ]);
                $intentService = $this->createMock(PaymentIntentService::class);
                $intentService->expects($this->once())
                    ->method('create')
                    ->willReturn($mockIntent);
                $stripeGateway = $this->createMock(StripeGatewayAdapter::class);
                $stripeGateway->method('getName')->willReturn('stripe');
                $mgr = $this->createMock(PaymentGatewayManager::class);
                $mgr->method('getGatewayForChurch')->willReturn($stripeGateway);

                $payCtrl = new PaymentController(
                    $stripeGateway,
                    $intentService,
                    $this->createMock(PaymentFinalizationService::class),
                    app(PaymentLinkService::class),
                    $mgr
                );
                $validPayToken = app(PaymentLinkService::class)->generateToken($child->id, 1);
                $intentReq = Request::create('/api/public/payment/create-intent', 'POST', [
                    'child_id' => $child->id,
                    'email' => 'parent@example.test',
                    'parent_name' => 'Parent',
                    'payment_method' => 'card',
                    'payment_token' => $validPayToken,
                ]);
                $intentRes = $payCtrl->createPaymentIntent($intentReq);
                $this->assertSame(200, $intentRes->getStatusCode());
                $this->assertSame('cs_test_1', $intentRes->getData(true)['client_secret']);
                $this->assertSame('Confirmation', $capturedStripeParams['metadata']['sacrament_type'] ?? null);
            } finally {
                \Stripe\ApiRequestor::setHttpClient(\Stripe\HttpClient\CurlClient::instance());
                Config::set('app.jwt_key', $originalKey);
                Config::set('services.stripe.secret', $originalStripeSecret);
            }
        });
    }

    public function test_report_html_escaping_like_escaping_and_receipt_transaction_rollback(): void
    {
        $this->withInMemoryDb(function () {
            Schema::connection('sqlite_audit_test')->table('receipts', function (Blueprint $table) {
                $table->text('notes')->nullable();
            });

            // 1. ChildReportService & AuditService escape LIKE wildcards
            $reportReq = Request::create('/api/admin/child-report/export', 'POST', [
                'sacrament_type' => 'First%Holy_Communion',
                'school' => 'St_Mary\\School%',
            ]);
            $exportQry = ChildReport::buildChildExportQuery($reportReq);
            $bindings = $exportQry->getBindings();
            $this->assertContains('%First\\%Holy\\_Communion%', $bindings);
            $this->assertContains('%St\\_Mary\\\\School\\%%', $bindings);

            // 2. sendTeacherClassReportEmail escapes untrusted HTML/XSS payloads
            $capturedHtml = '';
            Mail::shouldReceive('html')->once()->andReturnUsing(function (string $html, \Closure $callback) use (&$capturedHtml) {
                $capturedHtml = $html;
            });
            $reportClass = new class extends ChildReport {
                public static function getTeacherClassReport($request) {
                    return [
                        'teacher' => ['display_name' => 'Ms <script>alert(1)</script> Kelly', 'email' => 'teacher@example.test'],
                        'total' => 1,
                        'items' => [[
                            'no' => 1,
                            'child_name' => '<img src=x onerror=alert(2)>',
                            'father_name' => '<b>Parent</b>',
                            'mother_name' => 'St & Mary\'s "Primary"',
                            'email_address' => 'p@example.test',
                            'mobile_number' => '0871234567',
                            'status_label' => 'Approved',
                        ]],
                    ];
                }
            };
            $emailRes = $reportClass::sendTeacherClassReportEmail(Request::create('/api/admin/child-report/teacher-email', 'POST', [
                'teacher' => 'Ms <script>alert(1)</script> Kelly',
                'email' => 'teacher@example.test',
                'message' => 'Note: <script>steal()</script>',
            ]));
            $this->assertTrue($emailRes);
            $this->assertStringNotContainsString('<script>', $capturedHtml);
            $this->assertStringNotContainsString('<img src=x', $capturedHtml);
            $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $capturedHtml);
            $this->assertStringContainsString('&lt;img src=x onerror=alert(2)&gt;', $capturedHtml);

            // 3. ReceiptService::store wraps receipt + fee_waiver child_data sync in DB::transaction
            $child = Child::create([
                'uuid' => (string) Str::uuid(),
                'churches_id' => 1,
                'status' => 'COMPLETED',
                'child_data' => ['candidate_first_name' => 'Niamh'],
            ]);
            Child::saving(function () {
                throw new \RuntimeException('Simulated child save failure');
            });
            try {
                $res = Receipt::store((object) [
                    'child_id' => $child->id,
                    'amount' => 25,
                    'payment_type' => 'fee_waiver',
                ]);
                $this->assertNull($res);
                $this->assertSame(0, Receipt::where('child_id', $child->id)->count());
            } finally {
                Child::flushEventListeners();
            }
        });
    }

    public function test_security_hardening_auth_tokens_routes_bounds_jobs_and_validation_envelopes(): void
    {
        $originalKey = config('app.jwt_key');
        Config::set('app.jwt_key', $originalKey ?: 'unit-test-jwt-secret-key-minimum-32b');

        try {
            $this->withInMemoryDb(function () {
                Schema::connection('sqlite_audit_test')->table('users_list', function (Blueprint $table) {
                    $table->timestamp('password_changed_at')->nullable();
                    $table->unsignedBigInteger('created_user_id')->nullable();
                    $table->unsignedBigInteger('updated_user_id')->nullable();
                });

                $role = Role::create(['name' => 'super_user']);
                $parishRole = Role::create(['name' => 'parish_admin']);
                $type = Type::create(['name' => 'Administrator']);
                $activeChurch = Church::create(['name' => 'Active Parish', 'slug' => 'active-parish', 'status' => 'active']);
                $inactiveChurch = Church::create(['name' => 'Inactive Parish', 'slug' => 'inactive-parish', 'status' => 'inactive']);

                // 1. accessibleChurches excludes inactive churches for both super_user and parish_admin
                $super = User::create([
                    'churches_id' => $activeChurch->id,
                    'role_id' => $role->id,
                    'type_id' => $type->id,
                    'username' => 'super@example.test',
                    'display_name' => 'Super',
                    'email' => 'super@example.test',
                    'password' => Hash::make('OldSecret!123'),
                    'status' => 'active',
                ]);
                $inactiveUser = User::create([
                    'churches_id' => $inactiveChurch->id,
                    'role_id' => $parishRole->id,
                    'type_id' => $type->id,
                    'username' => 'inactive@example.test',
                    'display_name' => 'Inactive Parish User',
                    'email' => 'inactive@example.test',
                    'password' => Hash::make('OldSecret!123'),
                    'status' => 'active',
                ]);
                $this->assertSame([$activeChurch->id], $super->fresh()->accessibleChurches()->pluck('id')->all());
                $this->assertSame([], $inactiveUser->fresh()->accessibleChurches()->pluck('id')->all());

                // 2. UserService::store password update stamps password_changed_at via rotatePassword
                $priorJwt = JWT::encode([
                    'user' => ['id' => $super->id, 'churches_id' => $activeChurch->id],
                    'churches_id' => $activeChurch->id,
                    'iat' => time() - 20,
                    'expires_at' => time() + 3600,
                ], config('app.jwt_key'), 'HS256');
                $storeReq = Request::create('/api/admin/user/store', 'POST', [
                    'id' => $super->id,
                    'role_id' => $role->id,
                    'password' => 'UpdatedSecret!999',
                ]);
                $storeReq->setUserResolver(fn () => $super);
                User::store($storeReq);
                $this->assertNotNull($super->fresh()->password_changed_at);

                $mw = new AuthenticateApi;
                $oldTokenRes = $mw->handle(Request::create('/api/admin/user/index', 'POST', [], [], [], [
                    'HTTP_AUTHORIZATION' => 'Bearer '.$priorJwt,
                ]), fn () => response()->json(['ok' => true]));
                $this->assertSame(401, $oldTokenRes->getStatusCode());

                // 3. AuthenticateApi rejects cookie-only auth on GET (CSRF protection) while allowing Bearer
                $freshJwt = Token::encode([
                    'user' => ['id' => $super->id, 'churches_id' => $activeChurch->id],
                    'churches_id' => $activeChurch->id,
                ]);
                $cookieGetRes = $mw->handle(Request::create('/api/admin/child/1/pdf', 'GET', [], ['church_admin_session' => $freshJwt]), fn () => response()->json(['ok' => true]));
                $this->assertSame(401, $cookieGetRes->getStatusCode());
                $bearerGetRes = $mw->handle(Request::create('/api/admin/child/1/pdf', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$freshJwt]), fn () => response()->json(['ok' => true]));
                $this->assertSame(200, $bearerGetRes->getStatusCode());

                // 4. changeOwnPassword revokes cookie token and expires session cookies
                $pwdReq = Request::create('/api/admin/change-own-password', 'POST', [
                    'current_password' => 'UpdatedSecret!999',
                    'new_password' => 'NewerSecret!111',
                    'new_password_confirmation' => 'NewerSecret!111',
                ], ['church_admin_session' => $freshJwt]);
                $pwdReq->setUserResolver(fn () => $super->fresh());
                $pwdRes = (new AuthController)->changeOwnPassword($pwdReq);
                $this->assertSame(200, $pwdRes->getStatusCode());
                $this->assertTrue(Token::isRevoked($freshJwt));
                $clearedNames = collect($pwdRes->headers->getCookies())->map(fn ($c) => $c->getName())->all();
                $this->assertContains('church_admin_session', $clearedNames);
                $this->assertContains('token', $clearedNames);

                // 5. AuthenticateExternal rejects revoked tokens
                $extJwt = Token::encode(['external_key' => 'ext', 'expires_at' => time() + 600]);
                Token::revoke($extJwt);
                $extRes = (new AuthenticateExternal)->handle(
                    Request::create('/api/external/form/data', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$extJwt]),
                    fn () => response()->json(['ok' => true])
                );
                $this->assertSame(401, $extRes->getStatusCode());

                // 6. UsesTenantDb skips church scope for super users (parity with BelongsToChurch)
                $superReq = Request::create('/api/admin/form-options/index', 'POST');
                $superReq->setUserResolver(fn () => $super);
                $superReq->attributes->set('churches_id', $activeChurch->id);
                $superReq->attributes->set('use_tenant_db', false);
                $this->app->instance('request', $superReq);
                $this->assertStringNotContainsString('`teacher_school_mapping`.`churches_id` =', FormOptionMaster::query()->toSql());
            });

            // 7. Job uniqueId / failed hook, route throttles, request max bounds, and ValidationException 422
            $jobA = new SendMailJob(['email' => 'a@test.com', 'subject' => 'A', 'child_id' => 42]);
            $jobB = new SendMailJob(['email' => 'b@test.com', 'subject' => 'B', 'child_id' => 43]);
            $this->assertNotSame($jobA->uniqueId(), $jobB->uniqueId());
            $this->assertTrue(method_exists(NotifyRegistrationSyncFailure::class, 'failed'));

            $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($r) => $r->uri());
            $this->assertContains('throttle:public-api', $routes['api/health']->gatherMiddleware());
            $this->assertContains('throttle:api', $routes['api/admin/me']->gatherMiddleware());
            $this->assertContains('throttle:api', $routes['api/admin/logout']->gatherMiddleware());
            $this->assertContains('throttle:api', $routes['api/admin/switch-church']->gatherMiddleware());
            $this->assertContains('throttle:public-api', $routes['register/{child}']->gatherMiddleware());
            $this->assertContains('throttle:public-api', $routes['register/{child}/pdf']->gatherMiddleware());

            $regRules = (new PublicRegistrationRequest)->rules();
            $this->assertStringContainsString('max:', (string) $regRules['child_data.sacrament_type']);
            $this->assertStringContainsString('max:', (string) $regRules['continuation_token']);
            $this->assertStringContainsString('max:', (string) $regRules['sacrament_type']);
            $this->assertStringContainsString('max:', (string) $regRules['status']);

            $appValRes = (new ApplicationController)->getExternalToken(Request::create('/api/external/token', 'POST', []));
            $this->assertSame(422, $appValRes->getStatusCode());
            $this->assertArrayHasKey('errors', $appValRes->getData(true));

            $extValRes = (new ExternalFormController)->store(Request::create('/api/external/form/store', 'POST', []));
            $this->assertSame(422, $extValRes->getStatusCode());
            $this->assertArrayHasKey('errors', $extValRes->getData(true));
        } finally {
            Auth::forgetGuards();
            Config::set('app.jwt_key', $originalKey);
        }
    }
}

