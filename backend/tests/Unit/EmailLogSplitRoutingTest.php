<?php

namespace Tests\Unit;

use App\Helpers\Common;
use App\Jobs\Email\SendMailJob;
use App\Listeners\Audit\LogSentEmail;
use App\Models\Child\EmailLog;
use App\Models\Settings\TeacherList;
use App\Models\System\SystemEmailLog;
use App\Models\Teacher\TeacherEmailLog;
use App\Services\Email\EmailLogRouter;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage as SymfonySentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class EmailLogSplitRoutingTest extends TestCase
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

        foreach (['email_logs', 'teacher_email_logs', 'system_email_logs'] as $table) {
            Schema::create($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->id();
                $blueprint->unsignedBigInteger('churches_id')->nullable();
                if ($table === 'email_logs') {
                    $blueprint->unsignedBigInteger('child_id')->nullable();
                } elseif ($table === 'teacher_email_logs') {
                    $blueprint->unsignedBigInteger('teacher_id')->nullable();
                }
                $blueprint->string('uuid', 64)->unique();
                $blueprint->string('message_id')->nullable();
                $blueprint->string('to_email')->nullable();
                $blueprint->string('cc_email')->nullable();
                $blueprint->json('recipients')->nullable();
                $blueprint->string('subject');
                $blueprint->string('ref_no')->nullable();
                $blueprint->string('mail_type')->nullable();
                $blueprint->longText('html_content')->nullable();
                $blueprint->string('status')->default('pending');
                $blueprint->text('error_message')->nullable();
                $blueprint->integer('sent_user_id')->nullable();
                $blueprint->integer('created_user_id')->nullable();
                $blueprint->integer('updated_user_id')->nullable();
                $blueprint->integer('deleted_user_id')->nullable();
                $blueprint->softDeletes();
                $blueprint->timestamps();
            });
        }

        Schema::create('teacher_lists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('title')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('school')->nullable();
            $table->string('class')->nullable();
            $table->string('status')->default('active');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function test_router_resolves_channels_and_models(): void
    {
        $this->assertSame(EmailLog::class, EmailLogRouter::modelForChannel(EmailLogRouter::CHANNEL_CHILD));
        $this->assertSame(TeacherEmailLog::class, EmailLogRouter::modelForChannel(EmailLogRouter::CHANNEL_TEACHER));
        $this->assertSame(SystemEmailLog::class, EmailLogRouter::modelForChannel(EmailLogRouter::CHANNEL_SYSTEM));

        $this->assertSame(EmailLogRouter::CHANNEL_CHILD, EmailLogRouter::channelForOptions(['child_id' => 12]));
        $this->assertSame(EmailLogRouter::CHANNEL_TEACHER, EmailLogRouter::channelForOptions(['teacher_id' => 5]));
        $this->assertSame(EmailLogRouter::CHANNEL_TEACHER, EmailLogRouter::channelForOptions(['mail_type' => 'teacher_bulk_email']));
        $this->assertSame(EmailLogRouter::CHANNEL_TEACHER, EmailLogRouter::channelForOptions(['ref_no' => 'TCH-BULK-ABC123']));
        $this->assertSame(EmailLogRouter::CHANNEL_SYSTEM, EmailLogRouter::channelForOptions(['ref_no' => 'custom']));
    }

    public function test_send_mail_job_failed_updates_correct_table(): void
    {
        $teacherLog = TeacherEmailLog::create([
            'teacher_id' => 7,
            'to_email' => 'teacher@school.ie',
            'subject' => 'Roster',
            'ref_no' => 'TCH-BULK-001',
            'mail_type' => 'teacher_bulk_email',
            'status' => 'pending',
        ]);

        $systemLog = SystemEmailLog::create([
            'to_email' => 'admin@parish.ie',
            'subject' => 'System Alert',
            'ref_no' => 'custom',
            'mail_type' => 'custom',
            'status' => 'pending',
        ]);

        $teacherJob = new SendMailJob([
            'email' => 'teacher@school.ie',
            'subject' => 'Roster',
            'email_log_uuid' => $teacherLog->uuid,
            'email_log_channel' => EmailLogRouter::CHANNEL_TEACHER,
        ]);
        $teacherJob->failed(new \RuntimeException('SMTP timeout'));

        $systemJob = new SendMailJob([
            'email' => 'admin@parish.ie',
            'subject' => 'System Alert',
            'email_log_uuid' => $systemLog->uuid,
            'email_log_channel' => EmailLogRouter::CHANNEL_SYSTEM,
        ]);
        $systemJob->failed(new \RuntimeException('Connection refused'));

        $this->assertSame('failed', $teacherLog->fresh()->status);
        $this->assertSame('SMTP timeout', $teacherLog->fresh()->error_message);
        $this->assertSame('failed', $systemLog->fresh()->status);
        $this->assertSame('Connection refused', $systemLog->fresh()->error_message);
    }

    public function test_log_sent_email_listener_routes_to_correct_table(): void
    {
        $email = (new Email)
            ->from('noreply@parish.ie')
            ->to('teacher2@school.ie')
            ->subject('Teacher Notice')
            ->html('<p>Hello Teacher</p>');

        $symfonySent = new SymfonySentMessage(
            $email,
            new Envelope(new Address('noreply@parish.ie'), [new Address('teacher2@school.ie')])
        );
        $sentMessage = new SentMessage($symfonySent);

        Common::setPendingMailMetadata([
            'child_id' => null,
            'teacher_id' => 99,
            'ref_no' => 'TCH-BULK-XYZ',
            'email_log_uuid' => null,
            'email_log_channel' => EmailLogRouter::CHANNEL_TEACHER,
        ]);

        (new LogSentEmail)->handle(new MessageSent($sentMessage));
        Common::setPendingMailMetadata([]);

        $this->assertSame(1, TeacherEmailLog::count());
        $this->assertSame(0, EmailLog::count());
        $this->assertSame(0, SystemEmailLog::count());

        $log = TeacherEmailLog::query()->first();
        $this->assertSame(99, $log->teacher_id);
        $this->assertSame('teacher2@school.ie', $log->to_email);
        $this->assertSame('sent', $log->status);
    }

    public function test_teacher_tray_email_logs_reads_from_teacher_email_logs(): void
    {
        $teacher = TeacherList::create([
            'name' => 'Ms. Byrne',
            'email' => 'byrne@school.ie',
        ]);

        TeacherEmailLog::create([
            'teacher_id' => $teacher->id,
            'to_email' => 'byrne@school.ie',
            'subject' => 'Class List',
            'ref_no' => 'TCH-BULK-111',
            'mail_type' => 'teacher_bulk_email',
            'status' => 'sent',
        ]);

        $result = \App\Models\Child\Tray\TeacherTray::emailLogs(new Request([
            'teacher_id' => $teacher->id,
        ]));

        $this->assertSame(1, $result->total());
        $this->assertSame('Class List', $result->items()[0]->subject);
    }
}
