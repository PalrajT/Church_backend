<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // ponytail: migrate:fresh drops tables on the default connection, but external DB survives;
        // ensure external DB is clean on fresh migrations
        $defaultDb = config('database.connections.'.config('database.default').'.database');
        $extDb = config('database.connections.mysql_external.database');
        if ($extDb && $extDb !== $defaultDb) {
            DB::statement("DROP DATABASE IF EXISTS `{$extDb}`");
            DB::statement("CREATE DATABASE `{$extDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            DB::purge('mysql_external');
        }

        Schema::connection('mysql_main')->dropIfExists('password_reset_tokens');
        Schema::connection('mysql_main')->create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::connection('mysql_main')->create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('password_reset_tokens');
        Schema::connection('mysql_main')->dropIfExists('sessions');
    }
};
