<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('email_templates');
        Schema::connection('mysql_main')->create('email_templates', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('churches_id')->nullable();
            $table->string('ref_no')->nullable()->unique()->index();
            $table->string('name');
            $table->string('status')->default('active')->index();
            $table->boolean('is_manual_create')->default(false)->index();
            $table->string('apply_module')->nullable();
            $table->longText('template_content');
            $table->integer('created_user_id')->nullable();
            $table->integer('updated_user_id')->nullable();
            $table->integer('deleted_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();

        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('email_templates');
    }
};
