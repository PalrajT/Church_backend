<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * This migration creates the external_forms table in the EXTERNAL database.
 *
 * To run against the external DB:
 *   php artisan migrate --database=mysql --path=database/migrations/2026_08_28_100002_create_external_forms_table.php
 *
 * Or manually switch DB and run.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 0');
        Schema::connection('mysql_external')->dropIfExists('external_forms');
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 1');

        Schema::connection('mysql_external')->create('external_forms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('child_id'); // no FK constraint (different DB)
            $table->json('form_data')->nullable();
            $table->unsignedTinyInteger('status')->default(1); // 1=pending, 2=draft, 3=submitted
            $table->boolean('email_verified')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->integer('version')->default(0);
            $table->timestamps();

            $table->index('child_id');
            $table->index('status');
            $table->index(['child_id', 'status'], 'external_forms_child_status_idx');
        });
    }

    public function down(): void
    {
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 0');
        Schema::connection('mysql_external')->dropIfExists('external_forms');
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 1');
    }
};
