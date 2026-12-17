<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Child\ChildController;
use App\Models\Child\Child;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChildAuditLogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('application_status_master', function (Blueprint $table) {
            $table->increments('application_status_id');
            $table->string('application_status_name')->nullable();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedInteger('type_id')->nullable();
            $table->unsignedInteger('churches_id')->nullable();
            $table->timestamps();
        });

        Schema::create('children', function (Blueprint $table) {
            $table->increments('id');
            $table->uuid('uuid')->nullable();
            $table->unsignedInteger('churches_id')->nullable();
            $table->string('candidate_first_name')->nullable();
            $table->string('candidate_last_name')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('father_first_name')->nullable();
            $table->string('father_last_name')->nullable();
            $table->string('mother_first_name')->nullable();
            $table->string('mother_last_name')->nullable();
            $table->string('email_address')->nullable();
            $table->string('mobile_number')->nullable();
            $table->unsignedInteger('school_id')->nullable();
            $table->string('school_name')->nullable();
            $table->unsignedInteger('teacher_id')->nullable();
            $table->string('teacher_name')->nullable();
            $table->string('sacrament_type')->nullable();
            $table->string('parish')->nullable();
            $table->string('status')->nullable();
            $table->unsignedInteger('application_status_id')->nullable();
            $table->string('contribution_status')->nullable();
            $table->string('enrolment_form_status')->nullable();
            $table->decimal('registration_fees', 10, 2)->nullable();
            $table->decimal('invoice_amount', 10, 2)->nullable();
            $table->string('parents_group')->nullable();
            $table->string('payment_choice')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->unsignedInteger('created_user_id')->nullable();
            $table->json('child_data')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('audits', function (Blueprint $table) {
            $table->increments('id');
            $table->string('user_type')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('event');
            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');
            $table->text('old_values')->nullable();
            $table->text('new_values')->nullable();
            $table->text('url')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 1023)->nullable();
            $table->string('tags')->nullable();
            $table->timestamps();
        });
    }

    private function seedChildWithAudit(bool $softDelete = false): array
    {
        $uuid = (string) Str::uuid();
        $childId = DB::table('children')->insertGetId([
            'uuid' => $uuid,
            'churches_id' => 1,
            'candidate_first_name' => 'Jane',
            'candidate_last_name' => 'Doe',
            'is_archived' => false,
            'deleted_at' => $softDelete ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audits')->insert([
            'event' => 'created',
            'auditable_type' => Child::class,
            'auditable_id' => $childId,
            'old_values' => json_encode([]),
            'new_values' => json_encode(['candidate_first_name' => 'Jane']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['id' => $childId, 'uuid' => $uuid];
    }

    public function test_audit_log_accepts_child_id(): void
    {
        $child = $this->seedChildWithAudit();
        $controller = new ChildController();

        $response = $controller->auditLog(Request::create('/api/admin/child/audit-log/index', 'POST', [
            'child_id' => $child['id'],
        ]));

        $payload = $response->getData(true);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertCount(1, $payload['data']['data']);
    }

    public function test_audit_log_accepts_id(): void
    {
        $child = $this->seedChildWithAudit();
        $controller = new ChildController();

        $response = $controller->auditLog(Request::create('/api/admin/child/audit-log/index', 'POST', [
            'id' => $child['id'],
        ]));

        $payload = $response->getData(true);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertCount(1, $payload['data']['data']);
    }

    public function test_audit_log_accepts_uuid_and_soft_deleted_child(): void
    {
        $child = $this->seedChildWithAudit(softDelete: true);
        $controller = new ChildController();

        $response = $controller->auditLog(Request::create('/api/admin/child/audit-log/index', 'POST', [
            'uuid' => $child['uuid'],
        ]));

        $payload = $response->getData(true);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertCount(1, $payload['data']['data']);
    }

    public function test_audit_log_validates_missing_identifier(): void
    {
        $controller = new ChildController();

        $response = $controller->auditLog(Request::create('/api/admin/child/audit-log/index', 'POST', []));

        $payload = $response->getData(true);
        $this->assertSame(203, $response->getStatusCode());
        $this->assertFalse($payload['success']);
    }

    public function test_audit_log_returns_203_when_child_not_found(): void
    {
        $controller = new ChildController();

        $response = $controller->auditLog(Request::create('/api/admin/child/audit-log/index', 'POST', [
            'child_id' => 999999,
        ]));

        $payload = $response->getData(true);
        $this->assertSame(203, $response->getStatusCode());
        $this->assertFalse($payload['success']);
        $this->assertSame('Failed to retrieve audit logs.', $payload['message']);
    }
}
