<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('school_lists');
        Schema::connection('mysql_main')->create('school_lists', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('churches_id')->nullable();
            $table->string('name')->index();
            $table->string('type')->nullable();
            $table->string('status')->default('active')->index();
            $table->integer('sort_order')->default(0);
            $table->decimal('registration_fees', 10, 2)->nullable();
            $table->string('meeting_location', 255)->nullable();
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
        Schema::connection('mysql_main')->dropIfExists('school_lists');
        Schema::connection('mysql_main')->enableForeignKeyConstraints();
    }
};
