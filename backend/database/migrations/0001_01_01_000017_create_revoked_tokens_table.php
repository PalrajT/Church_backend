<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('revoked_tokens');
        Schema::connection('mysql_main')->create('revoked_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->index();
            $table->integer('user_id')->index();
            $table->dateTime('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('revoked_tokens');
    }
};
