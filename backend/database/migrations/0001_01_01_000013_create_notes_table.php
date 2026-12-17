<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('notes');
        Schema::connection('mysql_main')->create('notes', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('churches_id')->nullable();
            $table->string('entity_type');
            $table->integer('entity_id');
            $table->string('title')->nullable();
            $table->text('content');
            $table->string('content_format')->default('plain_text');
            $table->string('visibility_level')->default('staff_only')->index();
            $table->integer('created_user_id')->nullable();
            $table->integer('updated_user_id')->nullable();
            $table->integer('deleted_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();

            $table->index(['entity_type', 'entity_id']);

        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('notes');
    }
};
