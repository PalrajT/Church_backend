<?php

namespace Database\Seeders;

use App\Models\User\Role;
use App\Models\User\Type;
use App\Models\User\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $this->createUser(
            username: 'admin',
            displayName: 'Administrator',
            email: 'admin@church.com',
            password: 'adm|#123',
            role: 'Super User',
            type: 'Administrator',
        );
    }

    private function createUser(
        string $username,
        string $displayName,
        string $email,
        string $password,
        string $role,
        string $type,
        ?int $churchId = null,
    ): void {
        $roleId = Role::where('name', $role)->first()?->id
            ?? Role::whereRaw('LOWER(name) = ?', [strtolower($role)])->first()?->id
            ?? Role::first()?->id;

        $typeId = Type::where('name', $type)->first()?->id
            ?? Type::whereRaw('LOWER(name) = ?', [strtolower($type)])->first()?->id
            ?? Type::first()?->id;

        User::updateOrCreate(
            ['username' => $username],
            [
                'uuid' => Str::uuid()->toString(),
                'display_name' => $displayName,
                'email' => $email,
                'password' => Hash::make($password),
                'role_id' => $roleId,
                'type_id' => $typeId,
                'churches_id' => $churchId,
                'status' => 'active',
            ]
        );
    }
}
