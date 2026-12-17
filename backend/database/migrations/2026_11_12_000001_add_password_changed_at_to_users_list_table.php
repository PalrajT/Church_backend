<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::connection('mysql_main')->hasColumn('users_list', 'password_changed_at')) {
            Schema::connection('mysql_main')->table('users_list', function (Blueprint $table) {
                $table->timestamp('password_changed_at')->nullable()->after('password');
            });
        }
    }

    public function down(): void
    {
        if (Schema::connection('mysql_main')->hasColumn('users_list', 'password_changed_at')) {
            Schema::connection('mysql_main')->table('users_list', function (Blueprint $table) {
                $table->dropColumn('password_changed_at');
            });
        }
    }
};
