<?php

namespace Tests\Feature;

use App\Helpers\Token;
use App\Models\Child\Child;
use App\Models\Settings\TeacherList;
use App\Models\System\Church;
use App\Models\User\Role;
use App\Models\User\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

class TeacherClassReportTest extends BaseTestCase
{
    protected User $adminUser;

    protected Church $church;

    protected string $adminToken;

    protected TeacherList $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Disabled: writes data to the database.');

        $role = Role::firstOrCreate(['name' => 'super_user'], ['description' => 'Administrator']);

        $this->church = Church::firstOrCreate(
            ['slug' => 'holy-redeemer-parish'],
            [
                'uuid' => Str::uuid()->toString(),
                'name' => 'Holy Redeemer Parish',
                'status' => 'active',
            ]
        );

        $this->adminUser = User::firstOrCreate(
            ['username' => 'admin_teacher_test'],
            [
                'uuid' => Str::uuid()->toString(),
                'display_name' => 'Admin Teacher Test',
                'email' => 'admin_teacher@example.com',
                'password' => bcrypt('secret123'),
                'role_id' => $role->id,
                'status' => 'active',
                'churches_id' => $this->church->id,
            ]
        );

        $this->adminToken = Token::encode([
            'user' => [
                'id' => $this->adminUser->id,
                'role_id' => $this->adminUser->role_id,
            ],
            'churches_id' => $this->church->id,
        ]);

        $this->teacher = TeacherList::firstOrCreate(
            ['name' => 'Tom Magee'],
            [
                'title' => 'Mr.',
                'school' => "St. Cronan's School",
                'email' => 'tom.magee@example.com',
                'status' => 'active',
                'churches_id' => $this->church->id,
            ]
        );
    }

    public function test_teacher_class_report_form_data(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/admin/child-report/teacher-class-report/form-data');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'teachers',
                'sacraments',
            ],
        ]);
    }

    public function test_teacher_class_report_fetches_records_and_maps_fields(): void
    {
        $random = Str::random(6);
        $child = Child::create([
            'churches_id' => $this->church->id,
            'uuid' => Str::uuid()->toString(),
            'status' => 'NOT_SENT',
            'email_type' => 'confirmation',
            'baptism_cert_verify_status' => 'pending',
            'child_data' => [
                'candidate_first_name' => 'TEst child '.$random,
                'candidate_surname' => 'Oct 1',
                'father_first_name' => 'Fad2',
                'father_surname' => 'F2',
                'mother_first_name' => 'Mom1',
                'mother_surname' => 'M2',
                'sacrament_type' => 'Confirmation',
                'child_school' => "St. Cronan's School",
                'child_teacher' => "Mr. Tom Magee (St. Cronan's School)",
                'teacher_id' => $this->teacher->id,
                'parish' => 'Holy Redeemer',
            ],
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/admin/child-report/teacher-class-report', [
                'teacher_id' => $this->teacher->id,
                'sacrament_type' => 'All',
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $items = $response->json('data.items');
        $this->assertNotEmpty($items);
        $match = collect($items)->firstWhere('id', $child->id);
        $this->assertNotNull($match);
        $this->assertEquals('TEst child '.$random.' Oct 1', $match['child_name']);
        $this->assertEquals('Fad2 F2', $match['father_name']);
        $this->assertEquals('Mom1 M2', $match['mother_name']);
        $this->assertEquals('Confirmation', $match['sacrament_type']);
        $this->assertEquals('Pending', $match['baptism_status']);
        $this->assertEquals('Not Paid', $match['payment_status']);
        $this->assertEquals($this->teacher->school, $match['school']);
        $this->assertEquals('Holy Redeemer', $match['church']);
    }

    public function test_teacher_class_report_exports_csv(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->post('/api/admin/child-report/teacher-class-report/export', [
                'teacher_id' => $this->teacher->id,
                'sacrament_type' => 'All',
            ]);

        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
    }
}
