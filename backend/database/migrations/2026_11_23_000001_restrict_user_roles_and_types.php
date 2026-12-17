<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function connectionName(): string
    {
        return config('database.connections.mysql_main') ? 'mysql_main' : config('database.default');
    }

    public function up(): void
    {
        $conn = DB::connection($this->connectionName());

        // 1. Ensure 'Super User' and 'Administrator' exist in users_roles
        $conn->table('users_roles')->where('name', 'Super user')->update(['name' => 'Super User']);

        $superUserRole = $conn->table('users_roles')->where('name', 'Super User')->first();
        if (! $superUserRole) {
            $superRoleId = $conn->table('users_roles')->insertGetId([
                'name' => 'Super User',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $superRoleId = $superUserRole->id;
        }

        $adminRole = $conn->table('users_roles')->where('name', 'Administrator')->first();
        if (! $adminRole) {
            $adminRoleId = $conn->table('users_roles')->insertGetId([
                'name' => 'Administrator',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $adminRoleId = $adminRole->id;
        }

        // 2. Ensure 'Administrator' exists in users_types
        $adminType = $conn->table('users_types')->where('name', 'Administrator')->first();
        if (! $adminType) {
            $adminTypeId = $conn->table('users_types')->insertGetId([
                'name' => 'Administrator',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $adminTypeId = $adminType->id;
        }

        // 3. Reassign existing users in users_list
        $conn->table('users_list')
            ->where('username', 'admin')
            ->update(['role_id' => $superRoleId, 'type_id' => $adminTypeId]);

        $conn->table('users_list')
            ->where('username', '!=', 'admin')
            ->whereNotIn('role_id', [$superRoleId, $adminRoleId])
            ->update(['role_id' => $adminRoleId]);

        $conn->table('users_list')
            ->where('type_id', '!=', $adminTypeId)
            ->orWhereNull('type_id')
            ->update(['type_id' => $adminTypeId]);

        // 4. Delete obsolete roles and types
        $conn->table('users_roles')->whereNotIn('id', [$superRoleId, $adminRoleId])->delete();
        $conn->table('users_types')->where('id', '!=', $adminTypeId)->delete();
    }

    public function down(): void
    {
        $conn = DB::connection($this->connectionName());

        $conn->table('users_roles')->insertOrIgnore([
            ['name' => 'User', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $conn->table('users_types')->insertOrIgnore([
            ['id' => 2, 'name' => 'Consultant', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'name' => 'Secretary', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 4, 'name' => 'Account', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 6, 'name' => 'Agent', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
};
