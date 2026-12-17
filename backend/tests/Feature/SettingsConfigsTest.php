<?php

namespace Tests\Feature;

use App\Helpers\Token;
use App\Models\Settings\BaptismChurchList;
use App\Models\Settings\FormOptionMaster;
use App\Models\Settings\FormOptionValue;
use App\Models\Settings\SchoolList;
use App\Models\Settings\TeacherList;
use App\Models\System\Church;
use App\Models\User\Role;
use App\Models\User\User;
use Illuminate\Support\Str;
use Tests\TestCase;

class SettingsConfigsTest extends TestCase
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
            ['slug' => 'test-church'],
            [
                'uuid' => Str::uuid()->toString(),
                'name' => 'Test Church',
                'status' => 'active',
            ]
        );

        $this->adminUser = User::firstOrCreate(
            ['username' => 'admin_test'],
            [
                'uuid' => Str::uuid()->toString(),
                'display_name' => 'Admin Test',
                'email' => 'admin@example.com',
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
    }

    protected function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->adminToken,
            'Accept' => 'application/json',
        ];
    }

    // ───────────────────────────────────────────
    // SCHOOL LIST TESTS
    // ───────────────────────────────────────────

    public function test_school_list_index_and_form_data(): void
    {
        SchoolList::create([
            'churches_id' => $this->church->id,
            'name' => "St. Patrick's Academy",
            'status' => 'active',
            'sort_order' => 1,
        ]);
        SchoolList::create([
            'churches_id' => $this->church->id,
            'name' => 'Bray National School',
            'status' => 'active',
            'sort_order' => 2,
        ]);

        $response = $this->postJson('/api/admin/school-list/index', [
            'page' => 1,
            'limit' => 10,
        ], $this->authHeaders());

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 2);

        // Form data
        $formDataRes = $this->postJson('/api/admin/school-list/form-data', [], $this->authHeaders());
        $formDataRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['statuses']]);
    }

    public function test_school_list_store_create_and_update(): void
    {
        // Create
        $createRes = $this->postJson('/api/admin/school-list/store', [
            'name' => 'St Mary Primary School',
            'status' => 'active',
            'sort_order' => 1,
        ], $this->authHeaders());

        $createRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'St Mary Primary School');

        $schoolId = $createRes->json('data.id');

        // Update
        $updateRes = $this->postJson('/api/admin/school-list/store', [
            'id' => $schoolId,
            'name' => 'St Mary Senior School',
            'status' => 'active',
            'sort_order' => 2,
        ], $this->authHeaders());

        $updateRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'St Mary Senior School')
            ->assertJsonPath('data.sort_order', 2);
    }

    public function test_school_list_store_validation(): void
    {
        $response = $this->postJson('/api/admin/school-list/store', [
            'name' => '',
            'status' => 'invalid_status',
        ], $this->authHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'status']);
    }

    public function test_school_list_archive(): void
    {
        $school = SchoolList::create([
            'churches_id' => $this->church->id,
            'name' => 'Old Parish School',
            'status' => 'active',
        ]);

        // Archive
        $archiveRes = $this->postJson('/api/admin/school-list/archive', [
            'id' => $school->id,
            'status' => 'archived',
        ], $this->authHeaders());

        $archiveRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'archived');
    }

    // ───────────────────────────────────────────
    // TEACHER LIST TESTS
    // ───────────────────────────────────────────

    public function test_teacher_list_index_and_form_data(): void
    {
        TeacherList::create([
            'churches_id' => $this->church->id,
            'title' => 'Principal',
            'name' => 'Mr. Daniel Murphy',
            'status' => 'active',
            'sort_order' => 1,
        ]);

        $response = $this->postJson('/api/admin/teacher-list/index', [], $this->authHeaders());
        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1);

        // Form data contains statuses and titles
        $formDataRes = $this->postJson('/api/admin/teacher-list/form-data', [], $this->authHeaders());
        $formDataRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['statuses', 'titles']]);
    }

    public function test_teacher_list_store_create_update(): void
    {
        // Create
        $createRes = $this->postJson('/api/admin/teacher-list/store', [
            'title' => 'Teacher',
            'name' => "Ms. Sarah O'Brien",
            'status' => 'active',
            'sort_order' => 1,
        ], $this->authHeaders());

        $createRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', "Ms. Sarah O'Brien")
            ->assertJsonPath('data.title', 'Teacher');

        $teacherId = $createRes->json('data.id');

        // Update
        $updateRes = $this->postJson('/api/admin/teacher-list/store', [
            'id' => $teacherId,
            'title' => 'Vice Principal',
            'name' => "Ms. Sarah O'Brien",
            'status' => 'active',
        ], $this->authHeaders());

        $updateRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'Vice Principal');

        // Archive
        $archiveRes = $this->postJson('/api/admin/teacher-list/archive', [
            'id' => $teacherId,
            'status' => 'inactive',
        ], $this->authHeaders());

        $archiveRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'inactive');
    }

    // ───────────────────────────────────────────
    // BAPTISM CHURCH LIST TESTS
    // ───────────────────────────────────────────

    public function test_baptism_church_list_crud(): void
    {
        // Create
        $createRes = $this->postJson('/api/admin/baptism-church-list/store', [
            'name' => "St. Fergal's Parish",
            'status' => 'active',
            'sort_order' => 1,
        ], $this->authHeaders());

        $createRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', "St. Fergal's Parish");

        $churchId = $createRes->json('data.id');

        // Index
        $indexRes = $this->postJson('/api/admin/baptism-church-list/index', [
            'search' => 'Fergal',
        ], $this->authHeaders());

        $indexRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1);

        // Update
        $updateRes = $this->postJson('/api/admin/baptism-church-list/store', [
            'id' => $churchId,
            'name' => "St. Fergal's Main Parish Church",
            'status' => 'active',
        ], $this->authHeaders());

        $updateRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', "St. Fergal's Main Parish Church");

        // Archive
        $archiveRes = $this->postJson('/api/admin/baptism-church-list/archive', [
            'id' => $churchId,
            'status' => 'archived',
        ], $this->authHeaders());

        $archiveRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'archived');
    }

    // ───────────────────────────────────────────
    // PUBLIC LOOKUP TESTS
    // ───────────────────────────────────────────

    public function test_public_lookup_endpoints(): void
    {
        SchoolList::create(['name' => 'Active School', 'status' => 'active', 'sort_order' => 1]);
        SchoolList::create(['name' => 'Archived School', 'status' => 'archived', 'sort_order' => 2]);

        TeacherList::create(['title' => 'Mr.', 'name' => 'Active Teacher', 'status' => 'active', 'sort_order' => 1]);
        TeacherList::create(['title' => 'Mr.', 'name' => 'Inactive Teacher', 'status' => 'inactive', 'sort_order' => 2]);

        BaptismChurchList::create(['name' => 'Active Baptism Church', 'status' => 'active', 'sort_order' => 1]);
        BaptismChurchList::create(['name' => 'Archived Baptism Church', 'status' => 'archived', 'sort_order' => 2]);

        // Schools lookup
        $schoolsRes = $this->postJson('/api/public/lookup/schools');
        $schoolsRes->assertStatus(200)
            ->assertJsonPath('success', true);
        $schoolNames = collect($schoolsRes->json('data'))->pluck('name');
        $this->assertTrue($schoolNames->contains('Active School'));
        $this->assertFalse($schoolNames->contains('Archived School'));

        // Teachers lookup
        $teachersRes = $this->postJson('/api/public/lookup/teachers');
        $teachersRes->assertStatus(200)
            ->assertJsonPath('success', true);
        $teacherNames = collect($teachersRes->json('data'))->pluck('name');
        $this->assertTrue($teacherNames->contains('Active Teacher'));
        $this->assertFalse($teacherNames->contains('Inactive Teacher'));

        // Baptism churches lookup
        $churchesRes = $this->postJson('/api/public/lookup/baptism-churches');
        $churchesRes->assertStatus(200)
            ->assertJsonPath('success', true);
        $churchNames = collect($churchesRes->json('data'))->pluck('name');
        $this->assertTrue($churchNames->contains('Active Baptism Church'));
        $this->assertFalse($churchNames->contains('Archived Baptism Church'));
    }

    // ───────────────────────────────────────────
    // FORM OPTION MASTER WITH BAPTISM CHURCH TESTS
    // ───────────────────────────────────────────

    public function test_form_option_master_with_baptism_church_and_school(): void
    {
        $baptismChurch = BaptismChurchList::create([
            'name' => "St. Patrick's Cathedral",
            'status' => 'active',
            'sort_order' => 1,
        ]);

        $school = SchoolList::create([
            'name' => 'St. Patrick Primary School',
            'status' => 'active',
            'sort_order' => 1,
        ]);

        // Create Master referencing BaptismChurchList
        $createMasterRes = $this->postJson('/api/admin/form-option-master/store', [
            'churches_id' => $baptismChurch->id,
            'sacrament' => 'First Holy Communion',
            'question_type' => 'School',
            'status' => 'active',
            'sort_order' => 1,
        ], $this->authHeaders());

        $createMasterRes->assertStatus(200)
            ->assertJsonPath('success', true);
        $masterId = $createMasterRes->json('data.id');

        // Create Option Value referencing SchoolList
        $createValueRes = $this->postJson('/api/admin/form-option-master/values/store', [
            'form_option_master_id' => $masterId,
            'school_list_id' => $school->id,
            'sort_order' => 1,
            'other_option' => false,
            'home_schooled' => false,
            'status' => 'active',
        ], $this->authHeaders());

        $createValueRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.school_list_id', $school->id);

        // Fetch Master with church and option values
        $showRes = $this->postJson('/api/admin/form-option-master/show', [
            'id' => $masterId,
        ], $this->authHeaders());

        $showRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.church.name', "St. Patrick's Cathedral")
            ->assertJsonPath('data.option_values.0.school_list.name', 'St. Patrick Primary School');

        // Create Master for Question Type Church with option values from BaptismChurchList
        $createChurchMasterRes = $this->postJson('/api/admin/form-option-master/store', [
            'churches_id' => $baptismChurch->id,
            'sacrament' => 'Baptism',
            'question_type' => 'Church',
            'status' => 'active',
            'sort_order' => 1,
        ], $this->authHeaders());

        $createChurchMasterRes->assertStatus(200)
            ->assertJsonPath('success', true);
        $churchMasterId = $createChurchMasterRes->json('data.id');

        $createChurchValueRes = $this->postJson('/api/admin/form-option-master/values/store', [
            'form_option_master_id' => $churchMasterId,
            'baptism_church_list_id' => $baptismChurch->id,
            'sort_order' => 1,
            'other_option' => false,
            'home_schooled' => false,
            'status' => 'active',
        ], $this->authHeaders());

        $createChurchValueRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.baptism_church_list_id', $baptismChurch->id);

        $showChurchMasterRes = $this->postJson('/api/admin/form-option-master/show', [
            'id' => $churchMasterId,
        ], $this->authHeaders());

        $showChurchMasterRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.option_values.0.baptism_church_list.name', "St. Patrick's Cathedral");
    }

    public function test_public_lookup_form_options_for_school_church_and_teacher(): void
    {
        $baptismChurch = BaptismChurchList::create([
            'name' => "St. Mary's Parish",
            'status' => 'active',
            'sort_order' => 1,
        ]);

        $school = SchoolList::create([
            'name' => "St. Mary's National School",
            'registration_fees' => 50,
            'status' => 'active',
            'sort_order' => 1,
        ]);

        $teacher = TeacherList::create([
            'name' => 'Mrs. O\'Connor',
            'title' => 'Teacher',
            'status' => 'active',
            'sort_order' => 1,
        ]);

        // Create Master for School
        $schoolMasterRes = $this->postJson('/api/admin/form-option-master/store', [
            'churches_id' => $baptismChurch->id,
            'sacrament' => 'First Holy Communion',
            'question_type' => 'School',
            'status' => 'active',
            'sort_order' => 1,
        ], $this->authHeaders());
        $schoolMasterId = $schoolMasterRes->json('data.id');

        $this->postJson('/api/admin/form-option-master/values/store', [
            'form_option_master_id' => $schoolMasterId,
            'school_list_id' => $school->id,
            'sort_order' => 1,
            'other_option' => false,
            'home_schooled' => false,
            'status' => 'active',
        ], $this->authHeaders());

        // Test public lookup for School options by church name
        $publicSchoolRes = $this->postJson('/api/public/lookup/form-options', [
            'church_name' => "St. Mary's Parish",
            'sacrament' => 'First Holy Communion',
            'question_type' => 'School',
        ]);

        $publicSchoolRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.name', "St. Mary's National School")
            ->assertJsonPath('data.0.registration_fees', 50);

        // Test teacher lookup when master is configured
        $teacherMaster = FormOptionMaster::create([
            'churches_id' => $baptismChurch->id,
            'sacrament' => 'First Holy Communion',
            'question_type' => 'Teacher',
            'status' => 'active',
            'sort_order' => 1,
        ]);
        FormOptionValue::create([
            'form_option_master_id' => $teacherMaster->id,
            'teacher_list_id' => $teacher->id,
            'sort_order' => 1,
            'status' => 'active',
        ]);

        $publicTeacherRes = $this->postJson('/api/public/lookup/form-options', [
            'church_name' => "St. Mary's Parish",
            'sacrament' => 'First Holy Communion',
            'question_type' => 'Teacher',
        ]);
        $publicTeacherRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.name', 'Mrs. O\'Connor');

        // Test unconfigured church (e.g. Enniskerry) returns empty list for Teacher
        $publicUnconfiguredTeacherRes = $this->postJson('/api/public/lookup/form-options', [
            'church_name' => 'Enniskerry Church',
            'sacrament' => 'First Holy Communion',
            'question_type' => 'Teacher',
        ]);
        $publicUnconfiguredTeacherRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', []);
    }
}
