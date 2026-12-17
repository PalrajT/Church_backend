<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->disableForeignKeyConstraints();
        Schema::connection('mysql_main')->dropIfExists('baptism_church_lists');
        Schema::connection('mysql_main')->enableForeignKeyConstraints();

        Schema::connection('mysql_main')->create('baptism_church_lists', function (Blueprint $table) {
            $table->increments('id');
            $table->string('churches_id')->nullable()->index();
            $table->string('church_name')->index();
            $table->string('status')->default('active')->index();
            $table->integer('sort_order')->default(0);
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
        Schema::connection('mysql_main')->disableForeignKeyConstraints();
        Schema::connection('mysql_main')->dropIfExists('baptism_church_lists');
        Schema::connection('mysql_main')->enableForeignKeyConstraints();
    }
};
