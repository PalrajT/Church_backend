<?php

namespace Tests\Feature;

use App\Helpers\Token;
use App\Models\Child\Child;
use App\Models\Settings\SchoolList;
use App\Models\Settings\TeacherList;
use App\Models\System\Church;
use App\Models\User\Role;
use App\Models\User\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

class ChildExportReportTest extends BaseTestCase
{
    protected User $adminUser;

    protected Church $church;

    protected string $adminToken;

    protected TeacherList $teacher;

    protected SchoolList $school;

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
            ['username' => 'admin_child_export_test'],
            [
                'uuid' => Str::uuid()->toString(),
                'display_name' => 'Admin Child Export Test',
                'email' => 'admin_child_export@example.com',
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

        $this->school = SchoolList::firstOrCreate(
            ['name' => "St. Patrick's School"],
            [
                'churches_id' => $this->church->id,
                'status' => 'active',
            ]
        );

        $this->teacher = TeacherList::firstOrCreate(
            ['name' => 'Mary O Connor'],
            [
                'title' => 'Ms.',
                'school' => "St. Patrick's School",
                'email' => 'mary.oconnor@example.com',
                'status' => 'active',
                'churches_id' => $this->church->id,
            ]
        );
    }

    public function test_child_export_report_form_data(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/admin/child-report/export-report/form-data');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'sacraments',
                'schools',
                'teachers',
            ],
        ]);
    }

    public function test_child_export_report_view_fetches_records_and_maps_fields(): void
    {
        $random = Str::random(5);
        $child = Child::create([
            'churches_id' => $this->church->id,
            'uuid' => Str::uuid()->toString(),
            'status' => 'APPROVED',
            'email_type' => 'confirmation',
            'child_data' => [
                'candidate_first_name' => 'John '.$random,
                'candidate_surname' => 'Doe',
                'father_first_name' => 'Patrick',
                'father_surname' => 'Doe',
                'mother_first_name' => 'Sarah',
                'mother_surname' => 'Doe',
                'sacrament_type' => 'Confirmation',
                'child_daptism_place' => "St. Mary's Church",
                'child_school' => "St. Patrick's School",
                'child_teacher' => 'Ms. Mary O Connor',
                'mobile_number' => '+353871234567',
                'email_id' => 'sarah.doe@example.com',
            ],
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/admin/child-report/export-report', [
                'sacrament_type' => 'Confirmation',
                'school' => "St. Patrick's School",
            ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $items = $response->json('data.items');
        $this->assertNotEmpty($items);
        $match = collect($items)->firstWhere('id', $child->id);
        $this->assertNotNull($match);
        $this->assertEquals('John '.$random.' Doe', $match['child_name']);
        $this->assertEquals('Patrick Doe', $match['father_name']);
        $this->assertEquals('Sarah Doe', $match['mother_name']);
        $this->assertEquals('Confirmation', $match['sacrament_type']);
        $this->assertEquals("St. Mary's Church", $match['baptism_place']);
        $this->assertEquals("St. Patrick's School", $match['school']);
        $this->assertEquals('Ms. Mary O Connor', $match['teacher']);
        $this->assertEquals('+353871234567', $match['phone']);
        $this->assertEquals('sarah.doe@example.com', $match['email']);
    }

    public function test_child_export_report_csv_export(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->post('/api/admin/child-report/export', [
                'sacrament_type' => 'Confirmation',
            ]);

        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
    }
}
