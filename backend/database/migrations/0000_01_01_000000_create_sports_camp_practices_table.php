<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure practices database exists
        $dbName = config('database.connections.mysql_practices.database');
        if ($dbName) {
            DB::statement("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }

        Schema::connection('mysql_practices')->dropIfExists('tb_sports_camp_practices');

        Schema::connection('mysql_practices')->create('tb_sports_camp_practices', function (Blueprint $table) {
            $table->increments('practice_id');
            $table->string('practice_name', 255);
            $table->string('practice_email', 255)->nullable();
            $table->tinyInteger('practice_status')->default(1);
            $table->dateTime('created_date')->nullable();
            $table->integer('created_user')->nullable();
            $table->dateTime('updated_date')->nullable();
            $table->integer('updated_user')->nullable();
            $table->tinyInteger('is_deleted')->default(0);
            $table->dateTime('deleted_date')->nullable();
            $table->integer('deleted_user')->nullable();
        });

        // Seed default practices
        DB::connection('mysql_practices')->table('tb_sports_camp_practices')->insert([
            ['practice_id' => 1, 'practice_name' => 'church_1', 'practice_status' => 1, 'created_date' => '2024-04-06 16:33:06', 'is_deleted' => 0],
            ['practice_id' => 2, 'practice_name' => 'church_2', 'practice_status' => 1, 'created_date' => '2026-07-03 11:43:15', 'is_deleted' => 0],
        ]);
    }

    public function down(): void
    {
        Schema::connection('mysql_practices')->dropIfExists('tb_sports_camp_practices');
    }
};
