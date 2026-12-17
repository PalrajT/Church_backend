<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 0');
        Schema::connection('mysql_external')->dropIfExists('external_form_tokens');
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 1');

        Schema::connection('mysql_external')->create('external_form_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('child_id')->index(); // ponytail: no FK — cross-DB constraint not supported; enforced at app layer
            $table->string('church_name');
            $table->string('sacrament_type');
            $table->string('token', 36)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->string('status')->default('pending'); // pending, completed, expired
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index('token');
            $table->index('status');
        });
    }

    public function down(): void
    {
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 0');
        Schema::connection('mysql_external')->dropIfExists('external_form_tokens');
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 1');
    }
};
