<?php

namespace Tests\Unit;

use App\Helpers\EmailHelper;
use App\Http\Controllers\Admin\MailController;
use App\Jobs\Email\SendMailJob;
use App\Models\Child\Child;
use App\Models\Child\EmailLog;
use App\Models\Settings\EmailTemplate;
use App\Models\Settings\TeacherList;
use App\Models\System\SystemEmailLog;
use App\Models\Teacher\TeacherEmailLog;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

class UnifiedMailSendApiTest extends TestCase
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
        config()->set('database.connections.mysql_external', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        config()->set('audit.enabled', false);
        DB::purge('sqlite');
        DB::purge('mysql_external');

        Schema::connection('mysql_external')->create('external_forms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('child_id')->nullable();
            $table->json('form_data')->nullable();
            $table->integer('status')->default(1);
            $table->boolean('email_verified')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('mysql_external')->create('assigned_forms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('child_id')->nullable();
            $table->string('church_name')->nullable();
            $table->string('sacrament_type')->nullable();
            $table->unsignedBigInteger('external_form_config_id')->nullable();
            $table->unsignedBigInteger('external_form_id')->nullable();
            $table->integer('status')->default(1);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('mysql_external')->create('external_form_configs', function (Blueprint $table) {
            $table->id();
            $table->string('church_name')->nullable();
            $table->string('sacrament_type')->nullable();
            $table->timestamps();
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('name')->nullable();
            $table->string('ref_no')->nullable()->index();
            $table->string('subject')->nullable();
            $table->text('template_content')->nullable();
            $table->string('status')->default('active');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('teacher_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->unsignedBigInteger('teacher_id')->nullable()->index();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('system_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->unsignedBigInteger('child_id')->nullable()->index();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('teacher_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->unsignedBigInteger('teacher_id')->nullable()->index();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('system_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('children', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('status')->default('pending');
            $table->string('sacrament_type')->nullable();
            $table->string('email_type')->nullable();
            $table->string('candidate_first_name')->nullable()->index();
            $table->string('candidate_last_name')->nullable()->index();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('father_first_name')->nullable();
            $table->string('father_last_name')->nullable();
            $table->string('mother_first_name')->nullable();
            $table->string('mother_last_name')->nullable();
            $table->string('email_address')->nullable()->index();
            $table->string('idempotency_key')->nullable()->index();
            $table->json('child_data')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('teacher_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->unsignedBigInteger('teacher_id')->nullable()->index();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('system_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('teacher_lists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('title')->nullable();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('school')->nullable();
            $table->string('class')->nullable();
            $table->string('status')->default('active');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('teacher_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->unsignedBigInteger('teacher_id')->nullable()->index();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('system_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('practice_configurations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('copyright_name')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('teacher_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->unsignedBigInteger('teacher_id')->nullable()->index();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('system_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->unsignedBigInteger('child_id')->nullable();
            $table->string('status')->default('completed');
            $table->decimal('amount', 8, 2)->default(0);
            $table->decimal('base_amount', 8, 2)->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('teacher_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->unsignedBigInteger('teacher_id')->nullable()->index();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('system_email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable()->index();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('message_id')->nullable();
            $table->string('to_email')->nullable();
            $table->string('cc_email')->nullable();
            $table->string('subject')->nullable();
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->nullable();
            $table->text('html_content')->nullable();
            $table->json('recipients')->nullable();
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('sent_user_id')->nullable();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->unsignedBigInteger('child_id')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Queue::fake([SendMailJob::class]);
    }

    public function test_send_mail_with_predefined_template_and_child(): void
    {
        $template = EmailTemplate::create([
            'name' => 'Sacrament Notice for [[CHILD_NAME]]',
            'ref_no' => 'NOTICE_FHC',
            'template_content' => '<p>Dear Parent, [[CHILD_NAME]] is registered for First Holy Communion.</p>',
            'status' => 'active',
        ]);

        $child = Child::create([
            'uuid' => 'child-uuid-1',
            'sacrament_type' => 'First Holy Communion',
            'child_data' => [
                'candidate_first_name' => 'Michael',
                'candidate_last_name' => 'O\'Connor',
                'email_address' => 'parent.michael@example.com',
            ],
        ]);

        $request = new Request([
            'ref_no' => 'NOTICE_FHC',
            'child_id' => $child->id,
        ]);

        $result = EmailLog::sendMail($request);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['count']);

        $log = EmailLog::where('child_id', $child->id)->first();
        $this->assertNotNull($log);
        $this->assertEquals('parent.michael@example.com', $log->to_email);
        $this->assertStringContainsString('Michael', $log->subject);
        $this->assertStringContainsString('Michael O&#039;Connor', $log->html_content);

        Queue::assertPushed(SendMailJob::class, function ($job) {
            return $job->options['email'] === 'parent.michael@example.com'
                && str_contains($job->options['subject'], 'Michael');
        });
    }

    public function test_send_mail_runtime_custom_email(): void
    {
        $request = new Request([
            'to' => 'organizer@parish.ie',
            'subject' => 'Choir Rehearsal Rescheduled',
            'content' => '<p>Please note rehearsal starts at 7 PM.</p>',
            'wrap_layout' => false,
        ]);

        $result = EmailLog::sendMail($request);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['count']);

        $log = SystemEmailLog::where('to_email', 'organizer@parish.ie')->first();
        $this->assertNotNull($log);
        $this->assertNull(EmailLog::where('to_email', 'organizer@parish.ie')->first());
        $this->assertEquals('Choir Rehearsal Rescheduled', $log->subject);
        $this->assertStringContainsString('7 PM', $log->html_content);

        Queue::assertPushed(SendMailJob::class, function ($job) {
            return $job->options['email'] === 'organizer@parish.ie'
                && $job->options['subject'] === 'Choir Rehearsal Rescheduled';
        });
    }

    public function test_send_mail_hybrid_mode_with_template_and_overrides(): void
    {
        EmailTemplate::create([
            'name' => 'Standard Confirmation Notice',
            'ref_no' => 'HYBRID_REF',
            'template_content' => '<p>Candidate [[CHILD_NAME]] is invited to ceremony.</p>',
            'status' => 'active',
        ]);

        $child = Child::create([
            'uuid' => 'child-uuid-2',
            'child_data' => [
                'candidate_first_name' => 'Sarah',
                'candidate_last_name' => 'Murphy',
                'parent_email' => 'sarah.parent@example.com',
            ],
        ]);

        $request = new Request([
            'ref_no' => 'HYBRID_REF',
            'child_id' => $child->id,
            'subject' => 'URGENT: Rehearsal Change for Sarah Murphy',
        ]);

        $result = EmailLog::sendMail($request);

        $this->assertTrue($result['success']);
        $log = EmailLog::where('child_id', $child->id)->first();
        $this->assertNotNull($log);
        $this->assertEquals('URGENT: Rehearsal Change for Sarah Murphy', $log->subject);
        $this->assertStringContainsString('Sarah Murphy', $log->html_content);
    }

    public function test_send_mail_bulk_children(): void
    {
        EmailTemplate::create([
            'name' => 'Ceremony Reminder',
            'ref_no' => 'BULK_NOTICE',
            'template_content' => '<p>Hello [[CHILD_NAME]], see you at ceremony.</p>',
            'status' => 'active',
        ]);

        $c1 = Child::create([
            'child_data' => ['candidate_first_name' => 'Alice', 'email' => 'alice@example.com'],
        ]);
        $c2 = Child::create([
            'child_data' => ['candidate_first_name' => 'Bob', 'email' => 'bob@example.com'],
        ]);

        $request = new Request([
            'ref_no' => 'BULK_NOTICE',
            'child_ids' => [$c1->id, $c2->id],
        ]);

        $result = EmailLog::sendMail($request);

        $this->assertTrue($result['success']);
        $this->assertEquals(2, $result['count']);
        $this->assertEquals(2, EmailLog::count());

        Queue::assertPushed(SendMailJob::class, 2);
    }

    public function test_send_mail_bulk_teachers(): void
    {
        $teacher = TeacherList::create([
            'title' => 'Ms.',
            'name' => 'Keane',
            'email' => 'm.keane@school.ie',
            'school' => 'St. Patrick NS',
            'class' => '6th Class',
        ]);

        $request = new Request([
            'teacher_ids' => [$teacher->id],
            'subject' => 'Class Confirmation Roster',
            'content' => '<p>Your roster has been reviewed.</p>',
        ]);

        $result = EmailLog::sendMail($request);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['count']);

        $log = TeacherEmailLog::where('to_email', 'm.keane@school.ie')->first();
        $this->assertNotNull($log);
        $this->assertEquals($teacher->id, $log->teacher_id);
        $this->assertNull(EmailLog::where('to_email', 'm.keane@school.ie')->first());
        $this->assertEquals('Class Confirmation Roster', $log->subject);
    }

    public function test_send_mail_action_on_existing_log(): void
    {
        $log = EmailLog::create([
            'uuid' => 'log-uuid-abc',
            'to_email' => 'original@example.com',
            'subject' => 'Original Subject',
            'html_content' => '<p>Original content</p>',
            'status' => 'sent',
        ]);

        $request = new Request([
            'uuid' => 'log-uuid-abc',
            'action' => 'resend',
        ]);

        $result = EmailLog::sendMail($request);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['count']);
        $this->assertEquals('queued', $log->fresh()->status);
    }

    public function test_send_mail_validation_failure_when_no_recipients(): void
    {
        $request = new Request([
            'subject' => 'Lost Subject',
            'content' => 'No one to receive this',
        ]);

        $result = EmailLog::sendMail($request);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('No valid recipients', $result['error']);
    }

    public function test_mail_controller_send_endpoint(): void
    {
        EmailTemplate::create([
            'name' => 'Controller Template',
            'ref_no' => 'CTRL_TEST',
            'template_content' => '<p>Message for [[CHILD_NAME]]</p>',
            'status' => 'active',
        ]);

        $child = Child::create([
            'child_data' => ['candidate_first_name' => 'Liam', 'email' => 'liam@example.com'],
        ]);

        $controller = new MailController();
        $request = new Request([
            'ref_no' => 'CTRL_TEST',
            'child_id' => $child->id,
        ]);

        $response = $controller->send($request);
        $payload = json_decode($response->getContent(), true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertTrue($payload['data']['success']);
        $this->assertEquals(1, $payload['data']['count']);
    }
}
