<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ponytail: migrate:fresh only drops tables on the default connection, not mysql_external
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 0');
        Schema::connection('mysql_external')->dropIfExists('external_form_configs');
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 1');

        Schema::connection('mysql_external')->create('external_form_configs', function (Blueprint $table) {
            $table->id();
            $table->string('church_name');
            $table->string('sacrament_type');
            $table->string('form_type', 50)->default('forms');
            $table->string('form_name')->default('Enrolment Form');
            $table->json('fields');
            $table->timestamps();

            $table->unique(['church_name', 'sacrament_type']);
        });
    }

    public function down(): void
    {
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 0');
        Schema::connection('mysql_external')->dropIfExists('external_form_configs');
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 1');
    }
};
