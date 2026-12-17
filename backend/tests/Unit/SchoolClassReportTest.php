<?php

namespace Tests\Unit;

use App\Exports\Child\SchoolClassReportExport;
use App\Models\Child\Child;
use App\Services\Child\ChildReportService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

class SchoolClassReportTest extends TestCase
{
    protected static bool $booted = false;

    protected ChildReportService $reportService;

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

        Schema::dropIfExists('receipts');
        Schema::dropIfExists('teacher_lists');
        Schema::dropIfExists('school_lists');
        Schema::dropIfExists('children');

        Schema::create('children', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('uuid')->nullable();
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
            $table->string('status')->nullable();
            $table->string('email_type')->nullable();
            $table->string('baptism_cert_verify_status')->nullable();
            $table->timestamp('baptism_cert_verified_at')->nullable();
            $table->text('sacrament_notes')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('child_id');
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('base_amount', 10, 2)->nullable();
            $table->decimal('service_charge', 10, 2)->nullable();
            $table->string('payment_intent_id')->nullable();
            $table->string('payment_gateway')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('payment_type')->nullable();
            $table->string('status')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('teacher_lists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('title')->nullable();
            $table->string('name')->nullable();
            $table->string('class')->nullable();
            $table->string('school')->nullable();
            $table->string('email')->nullable();
            $table->string('status')->default('active');
            $table->integer('sort_order')->default(0);
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('school_lists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('name')->nullable();
            $table->string('status')->default('active');
            $table->integer('sort_order')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        $this->reportService = app(ChildReportService::class);
    }

    public function test_school_class_report_mapping_and_export(): void
    {
        DB::table('school_lists')->insert([
            'id' => 1,
            'name' => 'Bray School Project',
            'status' => 'active',
        ]);

        DB::table('teacher_lists')->insert([
            'id' => 1,
            'title' => 'Ms.',
            'name' => 'Creamer',
            'school' => "Bray School Project, St. Fergal's School",
            'status' => 'active',
        ]);

        DB::table('children')->insert([
            'id' => 1,
            'churches_id' => 1,
            'uuid' => 'test-uuid-1',
            'status' => 'APPROVED',
            'email_type' => 'communion',
            'baptism_cert_verify_status' => 'accepted',
            'child_data' => json_encode([
                'candidate_first_name' => 'Test student1',
                'candidate_surname' => 'Oct 12',
                'child_school' => 'Bray School Project',
                'teacher_id' => 1,
                'child_teacher' => 'Ms. Creamer',
                'sacrament_type' => 'First Holy Communion',
                'comments' => '',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('children')->insert([
            'id' => 2,
            'churches_id' => 1,
            'uuid' => 'test-uuid-2',
            'status' => 'NOT_SENT',
            'email_type' => 'confirmation',
            'baptism_cert_verify_status' => 'rejected',
            'child_data' => json_encode([
                'candidate_first_name' => 'bray-1',
                'candidate_surname' => 'bray-1',
                'child_school' => 'Bray School Project',
                'teacher_id' => 1,
                'child_teacher' => 'Ms. Creamer',
                'sacrament_type' => 'Confirmation',
                'reject_reason' => 'test reject',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Seed receipt for child 2 so payment status is paid
        DB::table('receipts')->insert([
            'child_id' => 2,
            'amount' => 105.00,
            'base_amount' => 105.00,
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = new Request(['school' => 'All', 'teacher' => 'select', 'sacrament_type' => 'All']);
        $result = $this->reportService->getSchoolClassReport($request);

        $this->assertEquals(2, $result['total']);
        $this->assertCount(2, $result['items']);

        // Check child 1
        $row1 = $result['items'][0];
        $this->assertEquals('Test student1 Oct 12', $row1['child_name']);
        $this->assertEquals('Bray School Project', $row1['school']);
        $this->assertStringContainsString('Ms. Creamer', $row1['teacher']);
        $this->assertEquals('First Holy Communion', $row1['sacrament_type']);
        $this->assertEquals('Yes', $row1['cert_recd']);
        $this->assertEquals('Not Paid', $row1['payment_status']);

        // Check child 2
        $row2 = $result['items'][1];
        $this->assertEquals('bray-1 bray-1', $row2['child_name']);
        $this->assertEquals('No', $row2['cert_recd']);
        $this->assertEquals('Full Paid', $row2['payment_status']);
        $this->assertEquals('test reject', $row2['comments']);

        // Check Export
        $export = new SchoolClassReportExport($result['items']);
        $headings = $export->headings();
        $this->assertContains('School', $headings);
        $this->assertContains('Teacher', $headings);
        $this->assertContains('CERT RECD', $headings);
        $this->assertContains('Payment Status', $headings);
        $this->assertContains('COMMENTS', $headings);

        $mapped = $export->map($result['items'][0]);
        $this->assertEquals('Bray School Project', $mapped[0]);
    }
}

