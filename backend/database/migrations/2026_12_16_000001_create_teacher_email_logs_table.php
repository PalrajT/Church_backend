<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('teacher_email_logs');
        Schema::connection('mysql_main')->create('teacher_email_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('churches_id')->nullable()->index();
            $table->unsignedInteger('teacher_id')->nullable()->index();
            $table->string('uuid')->unique();
            $table->string('message_id')->nullable()->index();
            $table->string('to_email')->index();
            $table->string('cc_email')->nullable();
            $table->json('recipients')->nullable();
            $table->string('subject');
            $table->string('ref_no')->nullable();
            $table->string('mail_type')->index();
            $table->longText('html_content')->nullable();
            $table->string('status')->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->integer('sent_user_id')->nullable();
            $table->integer('created_user_id')->nullable();
            $table->integer('updated_user_id')->nullable();
            $table->integer('deleted_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();

            $table->foreign('teacher_id')->references('id')->on('teacher_lists')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('teacher_email_logs');
    }
};
