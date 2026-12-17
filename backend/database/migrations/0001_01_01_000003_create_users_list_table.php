<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('users_list');
        Schema::connection('mysql_main')->create('users_list', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('churches_id')->nullable();
            $table->string('uuid')->unique();
            $table->string('username')->index();
            $table->string('display_name');
            $table->unsignedInteger('role_id')->nullable();
            $table->unsignedInteger('type_id')->nullable();
            $table->string('status');
            $table->string('email')->index();
            $table->string('mobile')->nullable();
            $table->string('password')->nullable();
            $table->integer('created_user_id')->nullable();
            $table->integer('updated_user_id')->nullable();
            $table->integer('deleted_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();

            $table->foreign('role_id')->references('id')->on('users_roles')->onDelete('set null');
            $table->foreign('type_id')->references('id')->on('users_types')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('users_list');
    }
};
