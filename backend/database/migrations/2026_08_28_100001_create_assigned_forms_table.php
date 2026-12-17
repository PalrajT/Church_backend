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
        Schema::connection('mysql_external')->dropIfExists('assigned_forms');
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 1');

        Schema::connection('mysql_external')->create('assigned_forms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('child_id')->index(); // ponytail: no FK — cross-DB; enforced at app layer
            $table->string('church_name');
            $table->string('sacrament_type'); // first_communion, confirmation
            $table->foreignId('external_form_config_id')->nullable()->constrained('external_form_configs')->onDelete('set null');
            $table->foreignId('external_form_id')->nullable(); // ID in external DB
            $table->unsignedTinyInteger('status')->default(1); // 1=pending, 2=submitted, 3=expired
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['child_id', 'sacrament_type']);
            $table->index('status');
            $table->index(['child_id', 'status'], 'assigned_forms_child_status_idx');
            $table->index(['external_form_id', 'child_id'], 'assigned_forms_ext_child_idx');
        });
    }

    public function down(): void
    {
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 0');
        Schema::connection('mysql_external')->dropIfExists('assigned_forms');
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 1');
    }
};
