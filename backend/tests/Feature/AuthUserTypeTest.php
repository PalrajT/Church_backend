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
use Tests\TestCase;

class AuthUserTypeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->markTestSkipped('Disabled: writes data to the database.');

        $this->seed(RoleSeeder::class);
        $this->seed(TypeSeeder::class);
        $this->seed(UserSeeder::class);
    }

    public function test_login_returns_canonical_user_types(): void
    {
        $logins = [
            ['username' => 'admin', 'password' => 'adm|#123', 'expected_role' => 'Super User'],
            ['username' => 'consultant', 'password' => 'consultant#123', 'expected_role' => 'Administrator'],
            ['username' => 'secretary', 'password' => 'secretary#123', 'expected_role' => 'Administrator'],
        ];

        foreach ($logins as $login) {
            $response = $this->postJson('/api/admin/login', [
                'username' => $login['username'],
                'password' => $login['password'],
            ]);

            $response->assertStatus(200);
            $data = $response->json('data');

            $this->assertNotEmpty($data['token']);
            $this->assertEquals('Administrator', $data['user']['type']['name']);
            $this->assertEquals(1, $data['user']['type']['id']);
            $this->assertEquals($login['expected_role'], $data['user']['role']['name']);

            // Decode token and verify claims
            $decoded = Token::decode($data['token']);
            $this->assertEquals(1, $decoded->user->type_id);
            $this->assertEquals('Administrator', $decoded->user->type_name);
        }
    }

    public function test_administrator_has_access_to_admin_endpoints(): void
    {
        $consultant = User::where('username', 'consultant')->first();
        $church = Church::first();
        $token = Token::encode([
            'user' => [
                'id' => $consultant->id,
                'username' => $consultant->username,
                'role_id' => $consultant->role_id,
                'type_id' => $consultant->type_id,
                'type_name' => $consultant->type->name,
            ],
            'churches_id' => $church?->id,
            'expires_at' => strtotime('+8 hours'),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/me');
        $response->assertStatus(200);
        $this->assertEquals('Administrator', $response->json('data.user.role.name'));
        $this->assertEquals('Administrator', $response->json('data.user.type.name'));
    }

    public function test_admin_has_full_access(): void
    {
        $admin = User::where('username', 'admin')->first();
        $church = Church::first();
        $token = Token::encode([
            'user' => [
                'id' => $admin->id,
                'username' => $admin->username,
                'role_id' => $admin->role_id,
                'type_id' => $admin->type_id,
                'type_name' => $admin->type->name,
            ],
            'churches_id' => $church?->id,
            'expires_at' => strtotime('+8 hours'),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/user/index');
        $response->assertStatus(200);
    }
}
