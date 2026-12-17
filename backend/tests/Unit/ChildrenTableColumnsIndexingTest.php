<?php

namespace Tests\Unit;

use App\Helpers\Common;
use App\Models\Child\Child;
use App\Models\Child\Tray\SubmittedList;
use App\Services\Child\ChildService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

class ChildrenTableColumnsIndexingTest extends TestCase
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

        Schema::dropIfExists('receipts');
        Schema::dropIfExists('payment_intents');
        Schema::dropIfExists('teacher_lists');
        Schema::dropIfExists('children');

        Schema::create('children', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('churches_id')->nullable();
            $table->string('uuid')->nullable();
            $table->string('candidate_first_name')->nullable()->index();
            $table->string('candidate_last_name')->nullable()->index();
            $table->date('date_of_birth')->nullable()->index();
            $table->string('gender')->nullable();
            $table->text('special_needs')->nullable();
            $table->string('father_first_name')->nullable();
            $table->string('father_last_name')->nullable()->index();
            $table->string('father_religion')->nullable();
            $table->string('mother_first_name')->nullable();
            $table->string('mother_last_name')->nullable()->index();
            $table->string('mother_maiden_name')->nullable();
            $table->string('mother_religion')->nullable();
            $table->string('email_address')->nullable()->index();
            $table->string('mobile_number')->nullable()->index();
            $table->string('parent_email_type')->nullable();
            $table->string('street_address')->nullable();
            $table->string('address_line_2')->nullable();
            $table->string('city')->nullable();
            $table->string('state_region')->nullable();
            $table->string('county')->nullable();
            $table->string('eircode')->nullable()->index();
            $table->string('country')->default('Ireland');
            $table->unsignedBigInteger('school_id')->nullable()->index();
            $table->string('school_name')->nullable()->index();
            $table->unsignedBigInteger('teacher_id')->nullable()->index();
            $table->string('teacher_name')->nullable()->index();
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
            $table->string('parish')->nullable()->index();
            $table->string('church_name')->nullable();
            $table->string('sacrament_type')->nullable()->index();
            $table->unsignedBigInteger('registration_form_id')->nullable();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->decimal('registration_fees', 10, 2)->default(0.00)->index();
            $table->decimal('invoice_amount', 10, 2)->default(0.00)->index();
            $table->string('payment_choice')->nullable()->index();
            $table->string('parents_group')->nullable()->index();
            $table->string('voluntary_contribution')->nullable();
            $table->string('share_contact_consent')->nullable();
            $table->boolean('is_privacy_agreed')->default(false);
            $table->boolean('commitment_agreed')->default(false);
            $table->text('signature')->nullable();
            $table->json('child_data')->nullable();
            $table->json('extra_attributes')->nullable();
            $table->string('status')->nullable()->index();
            $table->string('email_type')->nullable()->index();
            $table->string('idempotency_key')->nullable()->index();
            $table->string('contribution_status')->nullable();
            $table->string('enrolment_form_status')->nullable();
            $table->string('baptism_cert_verify_status')->nullable();
            $table->timestamp('baptism_cert_verified_at')->nullable();
            $table->unsignedBigInteger('baptism_cert_verified_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('payment_deadline_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->boolean('is_archived')->default(false)->index();
            $table->unsignedBigInteger('created_user_id')->nullable();
            $table->unsignedBigInteger('updated_user_id')->nullable();
            $table->unsignedBigInteger('deleted_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('teacher_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('child_id');
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('base_amount', 10, 2)->nullable();
            $table->string('payment_intent_id')->nullable();
            $table->string('payment_gateway')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('payment_type')->nullable();
            $table->string('status')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('child_id')->nullable();
            $table->string('unique_reference')->nullable();
            $table->string('status')->nullable();
            $table->decimal('amount', 8, 2)->default(0);
            $table->timestamps();
        });
    }

    public function test_child_mutator_unpacks_form_payload_into_concrete_columns(): void
    {
        $payload = [
            'candidate_first_name' => 'Liam',
            'candidate_surname' => 'O\'Connor',
            'child_dob' => '2015-05-12',
            'gender' => 'Male',
            'father_first_name' => 'Sean',
            'father_surname' => 'O\'Connor',
            'mother_first_name' => 'Fiona',
            'mother_surname' => 'O\'Connor',
            'email_address' => 'fiona.oconnor@example.com',
            'mobile' => '0871234567',
            'child_address1' => '12 Main Street',
            'child_town' => 'Bray',
            'child_county' => 'Wicklow',
            'child_eircode' => 'A98 X2Y1',
            'child_school' => 'St. Patrick\'s National School',
            'school_id' => 10,
            'child_teacher' => 'Ms. Murphy',
            'teacher_id' => 5,
            'sacrament_type' => 'Communion',
            'parish' => 'St. Peter\'s Parish',
            'registration_fees' => 30.00,
            'invoice_amount' => 30.00,
            'payment_choice' => 'Pay Online',
            'volunter_help' => 'Yes',
        ];

        $child = Child::withoutGlobalScope('church')->create([
            'uuid' => 'test-uuid-1',
            'churches_id' => 1,
            'child_data' => $payload,
            'status' => 'APPROVED',
        ]);

        // Verify concrete columns in database
        $this->assertEquals('Liam', $child->candidate_first_name);
        $this->assertEquals('O\'Connor', $child->candidate_last_name);
        $this->assertEquals('2015-05-12', $child->date_of_birth->format('Y-m-d'));
        $this->assertEquals('Male', $child->gender);
        $this->assertEquals('Sean', $child->father_first_name);
        $this->assertEquals('O\'Connor', $child->father_last_name);
        $this->assertEquals('Fiona', $child->mother_first_name);
        $this->assertEquals('O\'Connor', $child->mother_last_name);
        $this->assertEquals('fiona.oconnor@example.com', $child->email_address);
        $this->assertEquals('0871234567', $child->mobile_number);
        $this->assertEquals('12 Main Street', $child->street_address);
        $this->assertEquals('Bray', $child->city);
        $this->assertEquals('Wicklow', $child->county);
        $this->assertEquals('A98 X2Y1', $child->eircode);
        $this->assertEquals('St. Patrick\'s National School', $child->school_name);
        $this->assertEquals(10, $child->school_id);
        $this->assertEquals('Ms. Murphy', $child->teacher_name);
        $this->assertEquals(5, $child->teacher_id);
        $this->assertEquals('Communion', $child->sacrament_type);
        $this->assertEquals('St. Peter\'s Parish', $child->parish);
        $this->assertEquals(30.00, (float) $child->registration_fees);
        $this->assertEquals(30.00, (float) $child->invoice_amount);
        $this->assertEquals('Pay Online', $child->payment_choice);
        $this->assertEquals('Yes', $child->parents_group);
    }

    public function test_child_data_accessor_synthesizes_for_backwards_compatibility(): void
    {
        $child = Child::withoutGlobalScope('church')->create([
            'uuid' => 'test-uuid-2',
            'churches_id' => 1,
            'candidate_first_name' => 'Ciara',
            'candidate_last_name' => 'Kelly',
            'email_address' => 'kelly@example.com',
            'mobile_number' => '0861112233',
            'school_name' => 'St. Cronan\'s',
            'sacrament_type' => 'Confirmation',
            'parents_group' => 'Yes',
        ]);

        $synthesized = $child->child_data;

        $this->assertIsArray($synthesized);
        $this->assertEquals('Ciara', $synthesized['candidate_first_name']);
        $this->assertEquals('Ciara', $synthesized['child_firstname']);
        $this->assertEquals('Kelly', $synthesized['candidate_last_name']);
        $this->assertEquals('Kelly', $synthesized['child_surname']);
        $this->assertEquals('Ciara Kelly', $synthesized['child_name']);
        $this->assertEquals('kelly@example.com', $synthesized['email_address']);
        $this->assertEquals('kelly@example.com', $synthesized['parent_email']);
        $this->assertEquals('0861112233', $synthesized['mobile_number']);
        $this->assertEquals('St. Cronan\'s', $synthesized['school_name']);
        $this->assertEquals('St. Cronan\'s', $synthesized['child_school']);
        $this->assertEquals('Confirmation', $synthesized['sacrament_type']);
        $this->assertEquals('Yes', $synthesized['parents_group']);
        $this->assertEquals('Yes', $synthesized['volunter_help']);
    }

    public function test_submitted_list_model_inherits_accessors_and_fills_columns(): void
    {
        $submitted = SubmittedList::withoutGlobalScope('church')->create([
            'uuid' => 'test-uuid-3',
            'churches_id' => 1,
            'child_data' => [
                'candidate_first_name' => 'Patrick',
                'candidate_surname' => 'Murphy',
                'child_school' => 'St. Brigid\'s',
                'sacrament_type' => 'Communion',
            ],
            'status' => SubmittedList::STATUS_NOT_SENT,
        ]);

        $this->assertEquals('Patrick', $submitted->candidate_first_name);
        $this->assertEquals('Murphy', $submitted->candidate_last_name);
        $this->assertEquals('St. Brigid\'s', $submitted->school_name);
        $this->assertEquals('Communion', $submitted->sacrament_type);

        $data = $submitted->child_data;
        $this->assertEquals('Patrick', $data['candidate_first_name']);
        $this->assertEquals('Murphy', $data['child_surname']);

        // Check fields and search_fields configuration
        $this->assertContains('children.candidate_first_name', SubmittedList::$fields);
        $this->assertContains('children.candidate_last_name', SubmittedList::$fields);
        $this->assertArrayHasKey('candidate_first_name', SubmittedList::$search_fields);
        $this->assertEquals('children.candidate_first_name', SubmittedList::$search_fields['candidate_first_name']);
    }

    public function test_filter_child_data_queries_concrete_columns(): void
    {
        Child::withoutGlobalScope('church')->create([
            'uuid' => 'child-a',
            'churches_id' => 1,
            'candidate_first_name' => 'Alice',
            'candidate_last_name' => 'Smith',
            'sacrament_type' => 'Communion',
            'school_name' => 'St. Peter\'s School',
            'school_id' => 10,
            'teacher_name' => 'Mr. Walsh',
            'parents_group' => 'Yes',
        ]);

        Child::withoutGlobalScope('church')->create([
            'uuid' => 'child-b',
            'churches_id' => 1,
            'candidate_first_name' => 'Bob',
            'candidate_last_name' => 'Jones',
            'sacrament_type' => 'Confirmation',
            'school_name' => 'St. Mary\'s School',
            'school_id' => 20,
            'teacher_name' => 'Ms. Byrne',
            'parents_group' => 'No',
        ]);

        // Filter by sacrament_type
        $qry1 = Child::withoutGlobalScope('church')->newQuery();
        Common::filterChildData($qry1, Request::create('/test', 'GET', ['sacrament_type' => 'Communion']));
        $this->assertSame(['Alice'], $qry1->pluck('candidate_first_name')->all());

        // Filter by school name
        $qry2 = Child::withoutGlobalScope('church')->newQuery();
        Common::filterChildData($qry2, Request::create('/test', 'GET', ['school' => 'Mary']));
        $this->assertSame(['Bob'], $qry2->pluck('candidate_first_name')->all());

        // Filter by teacher
        $qry3 = Child::withoutGlobalScope('church')->newQuery();
        Common::filterChildData($qry3, Request::create('/test', 'GET', ['teacher' => 'Walsh']));
        $this->assertSame(['Alice'], $qry3->pluck('candidate_first_name')->all());

        // Filter by parents_group
        $qry4 = Child::withoutGlobalScope('church')->newQuery();
        Common::filterChildData($qry4, Request::create('/test', 'GET', ['parents_group' => 'Yes']));
        $this->assertSame(['Alice'], $qry4->pluck('candidate_first_name')->all());

        $qry5 = Child::withoutGlobalScope('church')->newQuery();
        Common::filterChildData($qry5, Request::create('/test', 'GET', ['parents_group' => 'No']));
        $this->assertSame(['Bob'], $qry5->pluck('candidate_first_name')->all());
    }

    public function test_find_duplicate_uses_indexed_columns_directly(): void
    {
        $existing = Child::withoutGlobalScope('church')->create([
            'uuid' => 'dup-uuid-1',
            'churches_id' => 1,
            'candidate_first_name' => 'Daniel',
            'candidate_last_name' => 'Doyle',
            'date_of_birth' => '2016-08-20',
            'sacrament_type' => 'First Holy Communion',
            'email_address' => 'doyle@example.com',
        ]);

        $service = new ChildService();

        // Exact match on first_name, last_name, sacrament
        $duplicate = $service->findDuplicate([
            'candidate_first_name' => 'Daniel',
            'candidate_surname' => 'Doyle',
            'sacrament_type' => 'First Holy Communion',
        ]);
        $this->assertNotNull($duplicate);
        $this->assertEquals($existing->id, $duplicate->id);

        // Different sacrament (e.g. Confirmation) should not be considered duplicate of First Holy Communion
        $nonDuplicate = $service->findDuplicate([
            'candidate_first_name' => 'Daniel',
            'candidate_surname' => 'Doyle',
            'sacrament_type' => 'Confirmation',
        ]);
        $this->assertNull($nonDuplicate);

        // Exclude current ID
        $excluded = $service->findDuplicate([
            'candidate_first_name' => 'Daniel',
            'candidate_surname' => 'Doyle',
            'sacrament_type' => 'First Holy Communion',
        ], $existing->id);
        $this->assertNull($excluded);
    }
}
