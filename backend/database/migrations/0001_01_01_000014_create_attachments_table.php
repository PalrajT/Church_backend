<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('attachments');
        Schema::connection('mysql_main')->create('attachments', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('churches_id')->nullable();
            $table->string('entity_type');
            $table->integer('entity_id');
            $table->string('description')->nullable();
            $table->string('original_name');
            $table->string('stored_name');
            $table->string('disk_path');
            $table->string('mime_type');
            $table->integer('file_size')->default(0);
            $table->string('status')->default('active')->index();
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
        Schema::connection('mysql_main')->dropIfExists('attachments');
    }
};
