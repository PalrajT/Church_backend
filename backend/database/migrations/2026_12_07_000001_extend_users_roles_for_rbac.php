<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
        $connName = $this->connectionName();

        Schema::connection($connName)->table('users_roles', function (Blueprint $table) use ($connName) {
            if (! Schema::connection($connName)->hasColumn('users_roles', 'description')) {
                $table->string('description')->nullable()->after('name');
            }
            if (! Schema::connection($connName)->hasColumn('users_roles', 'super_user_role')) {
                $table->boolean('super_user_role')->default(false)->after('description');
            }
            if (! Schema::connection($connName)->hasColumn('users_roles', 'user_access_menu_pages')) {
                $table->json('user_access_menu_pages')->nullable()->after('super_user_role');
            }
            if (! Schema::connection($connName)->hasColumn('users_roles', 'active_status')) {
                $table->boolean('active_status')->default(true)->after('user_access_menu_pages');
            }
            if (! Schema::connection($connName)->hasColumn('users_roles', 'created_user_id')) {
                $table->integer('created_user_id')->nullable()->after('active_status');
            }
            if (! Schema::connection($connName)->hasColumn('users_roles', 'updated_user_id')) {
                $table->integer('updated_user_id')->nullable()->after('created_user_id');
            }
            if (! Schema::connection($connName)->hasColumn('users_roles', 'deleted_user_id')) {
                $table->integer('deleted_user_id')->nullable()->after('updated_user_id');
            }
            if (! Schema::connection($connName)->hasColumn('users_roles', 'deleted_at')) {
                $table->dateTime('deleted_at')->nullable()->after('updated_at');
            }
        });

        DB::connection($connName)
            ->table('users_roles')
            ->where('name', 'Super User')
            ->update(['super_user_role' => true, 'active_status' => true]);
    }

    public function down(): void
    {
        $connName = $this->connectionName();

        Schema::connection($connName)->table('users_roles', function (Blueprint $table) use ($connName) {
            $columns = array_filter([
                'description',
                'super_user_role',
                'user_access_menu_pages',
                'active_status',
                'created_user_id',
                'updated_user_id',
                'deleted_user_id',
                'deleted_at',
            ], fn (string $col) => Schema::connection($connName)->hasColumn('users_roles', $col));

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
