<?php

namespace Tests\Feature;

use App\Helpers\Token;
use App\Models\System\Church;
use App\Models\User\Role;
use App\Models\User\Type;
use App\Models\User\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TypeSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    private string $superUserToken;
    private Role $adminRole;
    private Role $superRole;
    private Type $adminType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Disabled: writes data to the database.');

        $this->seed(RoleSeeder::class);
        $this->seed(TypeSeeder::class);
        $this->seed(UserSeeder::class);

        $this->superRole = Role::where('name', 'Super User')->first();
        $this->adminRole = Role::where('name', 'Administrator')->first();
        $this->adminType = Type::where('name', 'Administrator')->first();

        $superUser = User::where('username', 'admin')->first();
        $church = Church::first();

        $this->superUserToken = Token::encode([
            'user' => [
                'id' => $superUser->id,
                'username' => $superUser->username,
                'role_id' => $superUser->role_id,
                'type_id' => $superUser->type_id,
                'type_name' => $superUser->type?->name,
            ],
            'churches_id' => $church?->id,
            'expires_at' => strtotime('+8 hours'),
        ]);
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->postJson('/api/admin/user/index', ['page' => 1, 'limit' => 10])->assertUnauthorized();
    }

    public function test_form_data_returns_only_allowed_roles_and_type(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->superUserToken)
            ->postJson('/api/admin/user/form-data');

        $response->assertStatus(200);
        $roles = collect($response->json('data.roles'))->pluck('name')->all();
        $types = collect($response->json('data.types'))->pluck('name')->all();

        $this->assertEqualsCanonicalizing(['Super User', 'Administrator'], $roles);
        $this->assertEqualsCanonicalizing(['Administrator'], $types);
    }

    public function test_create_user_with_administrator_role_and_type_succeeds(): void
    {
        $username = 'test_admin_' . Str::random(6);
        $response = $this->withHeader('Authorization', 'Bearer '.$this->superUserToken)
            ->postJson('/api/admin/user/store', [
                'username' => $username,
                'display_name' => 'Test Administrator',
                'email' => $username.'@church.com',
                'password' => 'SecurePass123!',
                'role_id' => $this->adminRole->id,
                'type_id' => $this->adminType->id,
                'status' => 'active',
            ]);

        $response->assertStatus(200);
        $user = User::where('username', $username)->first();
        $this->assertNotNull($user);
        $this->assertEquals($this->adminRole->id, $user->role_id);
        $this->assertEquals($this->adminType->id, $user->type_id);
    }

    public function test_create_user_with_super_user_role_succeeds(): void
    {
        $username = 'test_super_' . Str::random(6);
        $response = $this->withHeader('Authorization', 'Bearer '.$this->superUserToken)
            ->postJson('/api/admin/user/store', [
                'username' => $username,
                'display_name' => 'Test Super User',
                'email' => $username.'@church.com',
                'password' => 'SecurePass123!',
                'role_id' => $this->superRole->id,
                'status' => 'active',
            ]);

        $response->assertStatus(200);
        $user = User::where('username', $username)->first();
        $this->assertNotNull($user);
        $this->assertEquals($this->superRole->id, $user->role_id);
        $this->assertEquals($this->adminType->id, $user->type_id);
    }

    public function test_create_user_with_invalid_role_is_rejected(): void
    {
        $username = 'test_invalid_role_' . Str::random(6);
        $response = $this->withHeader('Authorization', 'Bearer '.$this->superUserToken)
            ->postJson('/api/admin/user/store', [
                'username' => $username,
                'display_name' => 'Test Invalid',
                'email' => $username.'@church.com',
                'role_id' => 99999,
                'status' => 'active',
            ]);

        $response->assertStatus(203);
    }

    public function test_create_user_with_invalid_type_is_rejected(): void
    {
        $username = 'test_invalid_type_' . Str::random(6);
        $response = $this->withHeader('Authorization', 'Bearer '.$this->superUserToken)
            ->postJson('/api/admin/user/store', [
                'username' => $username,
                'display_name' => 'Test Invalid Type',
                'email' => $username.'@church.com',
                'role_id' => $this->adminRole->id,
                'type_id' => 99999,
                'status' => 'active',
            ]);

        $response->assertStatus(203);
    }

    public function test_administrator_role_passes_admin_middleware(): void
    {
        $adminUser = User::where('role_id', $this->adminRole->id)->first();
        $church = Church::first();

        $adminToken = Token::encode([
            'user' => [
                'id' => $adminUser->id,
                'username' => $adminUser->username,
                'role_id' => $adminUser->role_id,
                'type_id' => $adminUser->type_id,
                'type_name' => $adminUser->type?->name,
            ],
            'churches_id' => $church?->id,
            'expires_at' => strtotime('+8 hours'),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/me');

        $response->assertStatus(200);
        $this->assertEquals('Administrator', $response->json('data.user.role.name'));
        $this->assertEquals('Administrator', $response->json('data.user.type.name'));
    }

    public function test_administrator_can_access_user_index(): void
    {
        $adminUser = User::where('role_id', $this->adminRole->id)->first();
        $church = Church::first();

        $adminToken = Token::encode([
            'user' => [
                'id' => $adminUser->id,
                'username' => $adminUser->username,
                'role_id' => $adminUser->role_id,
                'type_id' => $adminUser->type_id,
                'type_name' => $adminUser->type?->name,
            ],
            'churches_id' => $church?->id,
            'expires_at' => strtotime('+8 hours'),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/user/index', ['page' => 1, 'limit' => 10]);

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));
    }

    public function test_administrator_can_create_user_scoped_to_their_church(): void
    {
        $adminUser = User::where('role_id', $this->adminRole->id)->first();
        $church = Church::first();

        $adminToken = Token::encode([
            'user' => [
                'id' => $adminUser->id,
                'username' => $adminUser->username,
                'role_id' => $adminUser->role_id,
                'type_id' => $adminUser->type_id,
                'type_name' => $adminUser->type?->name,
            ],
            'churches_id' => $church?->id,
            'expires_at' => strtotime('+8 hours'),
        ]);

        $username = 'admin_created_' . Str::random(6);
        $response = $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/user/store', [
                'username' => $username,
                'display_name' => 'Admin Created User',
                'email' => $username.'@church.com',
                'password' => 'SecurePass123!',
                'role_id' => $this->adminRole->id,
                'type_id' => $this->adminType->id,
                'status' => 'active',
            ]);

        $response->assertStatus(200);
        $createdUser = User::where('username', $username)->first();
        $this->assertNotNull($createdUser);
        $this->assertEquals($adminUser->churches_id, $createdUser->churches_id);
    }

    public function test_administrator_can_update_their_own_church(): void
    {
        $adminUser = User::where('role_id', $this->adminRole->id)->first();
        $church = Church::first();

        $adminToken = Token::encode([
            'user' => [
                'id' => $adminUser->id,
                'username' => $adminUser->username,
                'role_id' => $adminUser->role_id,
                'type_id' => $adminUser->type_id,
                'type_name' => $adminUser->type?->name,
            ],
            'churches_id' => $church?->id,
            'expires_at' => strtotime('+8 hours'),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/api/admin/church/update', [
                'id' => $church->id,
                'contact_phone' => '01-234-5678',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('01-234-5678', $church->fresh()->contact_phone);
    }
}
