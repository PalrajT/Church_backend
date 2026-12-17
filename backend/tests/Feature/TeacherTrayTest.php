<?php

namespace Tests\Feature;

use App\Helpers\Token;
use App\Models\Settings\TeacherList;
use App\Models\System\Church;
use App\Models\User\Role;
use App\Models\User\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

class TeacherTrayTest extends BaseTestCase
{
    protected User $adminUser;

    protected Church $church;

    protected string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Disabled: writes data to the database.');

        $role = Role::firstOrCreate(['name' => 'super_user'], ['description' => 'Administrator']);

        $this->church = Church::firstOrCreate(
            ['slug' => 'test-parish-tray'],
            ['name' => 'Test Parish Tray', 'status' => 'active']
        );

        $this->adminUser = User::first() ?? User::firstOrCreate(
            ['email' => 'admin.tray@test.com'],
            [
                'username' => 'admintray',
                'display_name' => 'Admin Tray User',
                'name' => 'Admin Tray User',
                'password' => bcrypt('Password123!'),
                'churches_id' => $this->church->id,
                'role_id' => $role->id,
                'status' => 'active',
            ]
        );

        $this->adminToken = Token::encode([
            'user' => [
                'id' => $this->adminUser->id,
                'role_id' => $this->adminUser->role_id,
            ],
            'churches_id' => $this->church->id,
        ]);
    }

    protected function authHeaders(): array
    {
        return [
            'Authorization' => "Bearer {$this->adminToken}",
            'Accept' => 'application/json',
        ];
    }

    public function test_teacher_tray_form_data(): void
    {
        $response = $this->postJson('/api/admin/child/teacher-tray/form-data', [], $this->authHeaders());

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'sacraments',
                    'schools',
                    'total',
                ],
            ]);
    }

    public function test_teacher_tray_index(): void
    {
        $response = $this->postJson('/api/admin/child/teacher-tray/index', [
            'page' => 1,
            'limit' => 10,
        ], $this->authHeaders());

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'data' => [
                        '*' => [
                            'id',
                            'name',
                            'class',
                            'school',
                            'email',
                            'status',
                            'teacher_name',
                            'sacrament_type',
                        ],
                    ],
                    'total',
                    'current_page',
                ],
            ]);
    }

    public function test_teacher_tray_bulk_email_and_logs(): void
    {
        $teacher = TeacherList::first();
        if (! $teacher) {
            $this->markTestSkipped('No teacher records available.');
        }

        $response = $this->postJson('/api/admin/child/teacher-tray/bulk-email', [
            'teacher_ids' => [$teacher->id],
            'subject' => 'Notice regarding class ceremony',
            'message' => 'Please note the dates for the upcoming practice session.',
        ], $this->authHeaders());

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $logRes = $this->postJson('/api/admin/child/teacher-tray/email-logs', [
            'teacher_id' => $teacher->id,
            'email' => $teacher->email,
        ], $this->authHeaders());

        $logRes->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_teacher_tray_sacrament_filtering_and_separate_rows(): void
    {
        // Create or update a teacher with both sacraments
        $dualTeacher = TeacherList::updateOrCreate(
            ['email' => 'dual.teacher@school.ie'],
            [
                'name' => 'Dual Sacrament Teacher',
                'title' => 'Ms.',
                'class' => '2nd & 6th Class',
                'school' => 'St. Fergal National School',
                'status' => 'active',
                'churches_id' => $this->church->id,
            ]
        );

        // All records
        $allRes = $this->postJson('/api/admin/child/teacher-tray/index', [
            'page' => 1,
            'limit' => 50,
        ], $this->authHeaders());

        $allRes->assertStatus(200);
        $allData = $allRes->json('data.data');
        $allTotal = $allRes->json('data.total');

        // Verify the dual teacher appears as one record with both sacraments
        $dualEntries = array_values(array_filter($allData, fn($t) => $t['id'] === $dualTeacher->id));
        $this->assertCount(1, $dualEntries);
        $this->assertStringContainsString('First Holy Communion', $dualEntries[0]['sacrament_type']);
        $this->assertStringContainsString('Confirmation', $dualEntries[0]['sacrament_type']);

        // Filter FHC
        $fhcRes = $this->postJson('/api/admin/child/teacher-tray/index', [
            'page' => 1,
            'limit' => 50,
            'sacrament_type' => 'First Holy Communion',
        ], $this->authHeaders());

        $fhcRes->assertStatus(200);
        $fhcData = $fhcRes->json('data.data');
        $fhcTotal = $fhcRes->json('data.total');

        $this->assertGreaterThan(0, $fhcTotal);
        foreach ($fhcData as $t) {
            $this->assertStringContainsStringIgnoringCase('communion', $t['sacrament_type']);
        }

        // Filter Confirmation
        $confRes = $this->postJson('/api/admin/child/teacher-tray/index', [
            'page' => 1,
            'limit' => 50,
            'sacrament_type' => 'Confirmation',
        ], $this->authHeaders());

        $confRes->assertStatus(200);
        $confData = $confRes->json('data.data');
        $confTotal = $confRes->json('data.total');

        $this->assertGreaterThan(0, $confTotal);
        foreach ($confData as $t) {
            $this->assertStringContainsStringIgnoringCase('confirmation', $t['sacrament_type']);
        }

        // Clean up test record so it doesn't pollute the database
        $dualTeacher->forceDelete();
    }
}

