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
        Schema::connection('mysql_external')->dropIfExists('external_form_submissions');
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 1');

        Schema::connection('mysql_external')->create('external_form_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('token_id')->constrained('external_form_tokens')->onDelete('cascade');
            $table->unsignedBigInteger('child_id'); // ponytail: no FK — cross-DB; enforced at app layer
            $table->json('form_data');
            $table->string('status')->default('submitted'); // draft, submitted
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['child_id', 'status']);
        });
    }

    public function down(): void
    {
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 0');
        Schema::connection('mysql_external')->dropIfExists('external_form_submissions');
        DB::connection('mysql_external')->statement('SET FOREIGN_KEY_CHECKS = 1');
    }
};
