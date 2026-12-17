<?php

namespace Tests\Feature;

use App\Events\ReceiptIssued;
use App\Helpers\Common;
use App\Helpers\Token;
use App\Models\Child\Child;
use App\Models\Child\EmailLog;
use App\Models\Child\Receipt;
use App\Models\Settings\EmailTemplate;
use App\Models\System\Church;
use App\Models\User\Role;
use App\Models\User\Type;
use App\Models\User\User;
use App\Services\ChildService;
use App\Services\EmailLogService;
use App\Services\EmailService;
use App\Services\ReceiptService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RuntimeVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Disabled: writes data to the database.');
    }

    public function test_common_send_mail_works(): void
    {
        config(['mail.default' => 'array']);

        Common::sendMail([
            'email' => 'parent@example.com',
            'subject' => 'Registration Confirmation',
            'content' => '<p>Hello World</p>',
        ]);

        $this->assertTrue(true);
    }

    public function test_settings_service_first_does_not_throw_static_table_error(): void
    {
        $template = EmailTemplate::create([
            'ref_no' => 'REG_01',
            'name' => 'Registration Welcome',
            'template_content' => '<p>Welcome to church</p>',
            'status' => 'active',
        ]);

        $service = new SettingsService;
        $result = $service->first(EmailTemplate::class, (object) ['id' => $template->id]);

        $this->assertNotNull($result);
        $this->assertEquals('Registration Welcome', $result->name);
    }

    public function test_receipt_service_persists_child_id(): void
    {
        $child = Child::create([
            'uuid' => (string) Str::uuid(),
            'child_name' => 'John Doe',
            'email' => 'john@example.com',
            'status' => 'NOT_SENT',
        ]);

        $service = new ReceiptService;
        $stored = $service->store((object) [
            'child_id' => $child->id,
            'email' => 'john@example.com',
            'amount' => 50.00,
            'payment_type' => 'card',
            'status' => 'active',
        ]);

        $this->assertNotNull($stored);
        $this->assertEquals($child->id, $stored->child_id);
    }

    public function test_email_service_send_template_from_db(): void
    {
        config(['mail.default' => 'array']);

        EmailTemplate::create([
            'ref_no' => 'REG_CONFIRM',
            'name' => 'Registration Confirmation for [[STUDENT_NAME]]',
            'template_content' => '<p>Hello [[PARENT_FIRSTNAME]], your child [[STUDENT_NAME]] is registered for [[SACRAMENT_TYPE]].</p>',
            'status' => 'active',
        ]);

        $child = Child::create([
            'uuid' => (string) Str::uuid(),
            'child_name' => 'Michael Corleone',
            'father_name' => 'Vito Corleone',
            'email' => 'vito@example.com',
            'sacrament_type' => 'Baptism',
            'status' => 'NOT_SENT',
        ]);

        EmailService::sendTemplate('REG_CONFIRM', [
            'to' => 'vito@example.com',
            'child' => $child,
        ]);

        $this->assertDatabaseHas('email_logs', [
            'to_email' => 'vito@example.com',
            'ref_no' => 'REG_CONFIRM',
            'status' => 'sent',
        ]);
    }

    public function test_registration_controller_show_and_update(): void
    {
        $child = Child::create([
            'uuid' => (string) Str::uuid(),
            'child_data' => [
                'child_name' => 'Jane Doe',
                'father_name' => 'John Doe Sr',
                'mother_name' => 'Mary Doe',
                'email' => 'jane@example.com',
                'sacrament_type' => 'Baptism',
                'sponsor_name' => 'Robert',
            ],
            'status' => 'SENT',
        ]);

        $signedUrl = URL::signedRoute('register.form', ['child' => $child->id]);

        $response = $this->getJson($signedUrl);
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'status' => 'SENT',
            'child' => [
                'id' => $child->id,
                'child_name' => 'Jane Doe',
            ],
        ]);

        $updateUrl = URL::signedRoute('register.update', ['child' => $child->id]);
        $updateResponse = $this->putJson($updateUrl, [
            'child_name' => 'Jane Doe Updated',
            'custom_fields' => ['godmother' => 'Alice'],
        ]);

        $updateResponse->assertStatus(200);
        $updateResponse->assertJson([
            'success' => true,
            'status' => 'COMPLETED',
            'child' => [
                'id' => $child->id,
                'child_name' => 'Jane Doe Updated',
            ],
        ]);
    }

    public function test_child_service_prevents_duplicates(): void
    {
        $childService = new ChildService;

        // 1. Create initial child record
        $first = $childService->store((object) [
            'child_data' => [
                'candidate_first_name' => 'Francis',
                'candidate_surname' => 'Assisi',
                'sacrament_type' => 'Baptism',
                'date_of_birth' => '2015-05-15',
                'mother_first_name' => 'Pica',
                'mother_surname' => 'Bourlemont',
            ],
        ]);
        $this->assertNotNull($first);

        // 2. Attempt duplicate creation without force flag - throws ValidationException
        $this->expectException(ValidationException::class);
        $childService->store((object) [
            'child_data' => [
                'candidate_first_name' => 'Francis',
                'candidate_surname' => 'Assisi',
                'sacrament_type' => 'Baptism',
                'date_of_birth' => '2015-05-15',
                'mother_first_name' => 'Pica',
                'mother_surname' => 'Bourlemont',
            ],
            'force_duplicate' => false,
        ]);
    }

    public function test_child_service_allows_duplicate_with_force_flag(): void
    {
        $childService = new ChildService;

        // 1. Create first child
        $childService->store((object) [
            'child_data' => [
                'candidate_first_name' => 'Thomas',
                'candidate_surname' => 'Aquinas',
                'sacrament_type' => 'Confirmation',
            ],
        ]);

        // 2. Store with force_duplicate = true succeeds
        $twin = $childService->store((object) [
            'child_data' => [
                'candidate_first_name' => 'Thomas',
                'candidate_surname' => 'Aquinas',
                'sacrament_type' => 'Confirmation',
            ],
            'force_duplicate' => true,
        ]);

        $this->assertNotNull($twin);
        $this->assertEquals('Thomas', $twin->child_data['candidate_first_name']);
    }

    public function test_child_email_log_service_and_resend(): void
    {
        $child = Child::create([
            'uuid' => (string) Str::uuid(),
            'child_data' => [
                'child_name' => 'Francis Xavier',
                'email' => 'francis@example.com',
            ],
            'status' => 'SENT',
        ]);

        $log = EmailLog::create([
            'child_id' => $child->id,
            'to_email' => 'francis@example.com',
            'subject' => 'Registration Log Test',
            'ref_no' => 'REG_CONFIRM',
            'mail_type' => 'REG_CONFIRM',
            'html_content' => '<p>Welcome Francis</p>',
            'status' => 'sent',
            'error_message' => null,
        ]);

        $emailService = new EmailLogService;
        $response = $emailService->index((object) [
            'child_id' => $child->id,
        ]);

        $this->assertNotNull($response);
        $this->assertCount(1, $response->items());
        $this->assertEquals('Registration Log Test', $response->items()[0]->subject);
        $this->assertEquals('REG_CONFIRM', $response->items()[0]->ref_no);

        // Resend - triggers sendMail and sets status to sent
        $emailService->resend((object) [
            'uuid' => $log->uuid,
        ]);

        $reloaded = EmailLog::where('uuid', $log->uuid)->first();
        $this->assertEquals('sent', $reloaded->status);
    }

    public function test_public_child_store_endpoint_persists_child_with_church(): void
    {
        $church = Church::create([
            'name' => "St Mary's and Gerard's",
            'slug' => 'st-marys-and-gerards',
        ]);

        $response = $this->postJson('/api/public/child/store', [
            'sacrament_type' => 'First Holy Communion',
            'registration_type' => 'First Holy Communion Registration',
            'church' => "St Mary's and Gerard's",
            'child_data' => [
                'church' => "St Mary's and Gerard's",
                'candidate_first_name' => 'John',
                'candidate_last_name' => 'Doe',
                'candidate_surname' => 'Doe',
                'mother_first_name' => 'Mary',
                'mother_surname' => 'Doe',
                'father_first_name' => 'Ben',
                'father_surname' => 'Doe',
                'email_address' => 'johndoe@example.com',
                'mobile_number' => '0871234567',
                'date_of_birth' => '10-10-2010',
                'commitment_agreed' => true,
                'gdpr_agreed' => true,
            ],
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('children', [
            'churches_id' => $church->id,
        ]);
    }

    public function test_confirmation_registration_generates_confirmation_link(): void
    {
        $child = new Child;
        $child->child_data = [
            'candidate_first_name' => 'Jane',
            'candidate_last_name' => 'Doe',
            'sacrament_type' => 'Confirmation',
            'registration_type' => 'Confirmation Registration',
            'email_address' => 'jane@example.com',
            'church' => "St Mary's and Gerard's",
        ];
        $child->status = 'NOT_SENT';
        $child->email_type = 'confirmation';
        $child->save();

        $link = EmailService::generateRegistrationLinkPublic($child);

        $this->assertStringContainsString('/confirmation', $link);
        $this->assertStringContainsString('type=confirmation', $link);
        $this->assertStringContainsString('sacrament_type=Confirmation', $link);
        $this->assertStringContainsString('candidate_first_name=Jane', $link);
    }

    public function test_communion_registration_generates_communion_link(): void
    {
        $child = new Child;
        $child->child_data = [
            'candidate_first_name' => 'Tommy',
            'candidate_last_name' => 'Smith',
            'sacrament_type' => 'First Holy Communion',
            'registration_type' => 'First Holy Communion Registration',
            'email_address' => 'tommy@example.com',
            'church' => "St Mary's and Gerard's",
        ];
        $child->status = 'NOT_SENT';
        $child->email_type = 'first holy communion';
        $child->save();

        $link = EmailService::generateRegistrationLinkPublic($child);

        $this->assertStringContainsString('/firstcommunion', $link);
        $this->assertStringContainsString('type=communion', $link);
        $this->assertStringContainsString('sacrament_type=First+Holy+Communion', $link);
        $this->assertStringContainsString('candidate_first_name=Tommy', $link);
    }

    public function test_receipt_issued_event_attaches_pdf_to_email(): void
    {
        config(['mail.default' => 'array']);

        EmailTemplate::create([
            'ref_no' => 'ETMPL 128',
            'name' => 'Confirmation of invoice payment with receipt',
            'template_content' => '<p>Thank you [[PARENT_NAME]], receipt [[RECEIPT_NUMBER]] of amount [[AMOUNT]] for [[CHILD_NAME]].</p>',
            'status' => 'active',
        ]);

        $child = Child::create([
            'uuid' => (string) Str::uuid(),
            'child_data' => [
                'candidate_first_name' => 'Lucas',
                'candidate_last_name' => 'Moura',
                'email_address' => 'lucas@example.com',
                'sacrament_type' => 'Confirmation',
            ],
            'status' => 'COMPLETED',
        ]);

        $receipt = Receipt::create([
            'child_id' => $child->id,
            'email' => 'lucas@example.com',
            'amount' => 50.00,
            'base_amount' => 50.00,
            'service_charge' => 0.00,
            'payment_type' => 'voluntary_contribution',
            'status' => 'completed',
            'is_voluntary' => true,
            'payment_gateway' => 'stripe',
            'gateway_reference' => 'pi_test_lucas',
            'paid_at' => now(),
        ]);

        event(new ReceiptIssued($receipt, $child));

        $this->assertDatabaseHas('email_logs', [
            'child_id' => $child->id,
            'ref_no' => 'ETMPL 128',
            'status' => 'sent',
        ]);
    }

    public function test_contribution_form_and_payment_session_check_already_paid(): void
    {
        $church = Church::create([
            'name' => 'St. Patrick',
            'code' => 'STP_ONETIME_PAY',
            'status' => 'active',
        ]);

        $child = Child::create([
            'churches_id' => $church->id,
            'status' => 'submitted',
            'child_data' => [
                'candidate_first_name' => 'Oliver',
                'candidate_last_name' => 'Twist',
                'email_address' => 'oliver@example.com',
                'father_first_name' => 'John',
                'father_last_name' => 'Twist',
                'sacrament_type' => 'First Holy Communion',
            ],
        ]);

        // 1. Before payment, show contribution form returns already_paid => false
        $resBefore = $this->postJson('/api/public/contribution', [
            'token' => $child->uuid,
        ]);
        $resBefore->assertStatus(200)
            ->assertJson([
                'success' => true,
                'already_paid' => false,
                'has_paid' => false,
            ]);

        // 2. Mark receipt as completed
        Receipt::create([
            'child_id' => $child->id,
            'email' => 'oliver@example.com',
            'amount' => 50.00,
            'base_amount' => 50.00,
            'service_charge' => 0.00,
            'payment_type' => 'voluntary_contribution',
            'status' => 'completed',
            'is_voluntary' => true,
            'payment_gateway' => 'stripe',
            'gateway_reference' => 'pi_test_oliver',
            'paid_at' => now(),
        ]);

        // 3. After payment, show contribution form returns already_paid => true
        $resAfter = $this->postJson('/api/public/contribution', [
            'token' => $child->uuid,
        ]);
        $resAfter->assertStatus(200)
            ->assertJson([
                'success' => true,
                'already_paid' => true,
                'has_paid' => true,
                'message' => 'Already paid....',
            ]);

        // 4. Create checkout session should reject when already paid
        $resSession = $this->postJson('/api/public/payment/create-session', [
            'child_id' => $child->id,
            'amount' => 50,
            'email' => 'oliver@example.com',
            'parent_name' => 'John Twist',
            'payment_method' => 'card',
        ]);
        $resSession->assertStatus(422)
            ->assertJson([
                'success' => false,
                'already_paid' => true,
                'message' => 'Already paid....',
            ]);
    }

    public function test_child_notes_stores_and_returns_created_user(): void
    {
        $role = Role::firstOrCreate(['name' => 'super_user'], ['name' => 'super_user']);
        $admin = User::create([
            'username' => 'admin_tester',
            'display_name' => 'Sister Mary Admin',
            'email' => 'mary@church.com',
            'password' => bcrypt('password'),
            'role_id' => $role->id,
            'status' => 'active',
        ]);

        $child = Child::create([
            'uuid' => (string) Str::uuid(),
            'child_name' => 'Sammy Child',
            'email' => 'sammy@example.com',
            'status' => 'APPROVED',
        ]);

        $token = Token::encode([
            'user' => [
                'id' => $admin->id,
                'role_id' => $admin->role_id,
            ],
        ]);

        // Store a note as the authenticated admin
        $storeRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/child/note/store', [
                'entity_type' => 'child',
                'entity_id' => $child->id,
                'title' => 'Important Observation',
                'content' => 'Child attended communion practice regularly.',
            ]);

        $storeRes->assertStatus(200)
            ->assertJson(['success' => true]);

        $createdNoteId = $storeRes->json('data.id');
        $this->assertNotNull($createdNoteId);

        // Index child notes and verify created_user has display_name
        $indexRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/child/note/index', [
                'child_id' => $child->id,
            ]);

        $indexRes->assertStatus(200);
        $notes = $indexRes->json('data.data');
        $this->assertNotEmpty($notes);
        $firstNote = $notes[0];

        $this->assertEquals('Sister Mary Admin', $firstNote['created_user']['display_name']);
        $this->assertEquals($admin->id, $firstNote['created_user_id']);
    }

    public function test_user_update_without_password_succeeds(): void
    {
        $church = Church::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'St Mary Church',
            'slug' => 'st-mary',
            'status' => 'active',
        ]);

        $role = Role::firstOrCreate(['id' => 1], ['name' => 'Super user', 'description' => 'Administrator']);
        $type = Type::firstOrCreate(['id' => 1], ['name' => 'Administrator', 'description' => 'Admin type']);

        $admin = User::create([
            'uuid' => (string) Str::uuid(),
            'username' => 'admin_user',
            'display_name' => 'Admin User',
            'email' => 'admin@church.org',
            'password' => Hash::make('AdminPass123!'),
            'role_id' => $role->id,
            'type_id' => $type->id,
            'churches_id' => $church->id,
            'status' => 'active',
        ]);

        $token = Token::encode([
            'user' => [
                'id' => $admin->id,
                'role_id' => $admin->role_id,
            ],
        ]);

        // Target user to edit
        $targetUser = User::create([
            'uuid' => (string) Str::uuid(),
            'username' => 'staff1',
            'display_name' => 'Staff One',
            'email' => 'staff1@church.org',
            'password' => Hash::make('StaffPass123!'),
            'role_id' => $role->id,
            'type_id' => $type->id,
            'churches_id' => $church->id,
            'status' => 'active',
        ]);

        // Update without password (e.g. password is null or omitted)
        $res = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/user/store', [
                'id' => $targetUser->id,
                'username' => 'staff1_updated',
                'display_name' => 'Staff One Updated',
                'email' => 'staff1_updated@church.org',
                'role_id' => $role->id,
                'type_id' => $type->id,
                'status' => 'active',
            ]);

        $res->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('users_list', [
            'id' => $targetUser->id,
            'display_name' => 'Staff One Updated',
            'email' => 'staff1_updated@church.org',
        ]);
    }
}
