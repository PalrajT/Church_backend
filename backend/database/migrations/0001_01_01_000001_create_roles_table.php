<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('system_menu_actions');
        Schema::connection('mysql_main')->dropIfExists('system_menu_pages');
        Schema::connection('mysql_main')->dropIfExists('users_roles');

        Schema::connection('mysql_main')->create('users_roles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->boolean('super_user_role')->default(false);
            $table->json('user_access_menu_pages')->nullable();
            $table->boolean('active_status')->default(true);
            $table->integer('created_user_id')->nullable();
            $table->integer('updated_user_id')->nullable();
            $table->integer('deleted_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
        });

        Schema::connection('mysql_main')->create('system_menu_pages', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('ref_key')->unique();
            $table->unsignedInteger('parent_id')->nullable()->index();
            $table->unsignedTinyInteger('level')->default(1);
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('active_status')->default(true);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();

            $table->foreign('parent_id')
                ->references('id')
                ->on('system_menu_pages')
                ->onDelete('cascade');
        });

        Schema::connection('mysql_main')->create('system_menu_actions', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('menu_page_id')->index();
            $table->string('name');
            $table->string('action_key');
            $table->boolean('active_status')->default(true);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();

            $table->unique(['menu_page_id', 'action_key']);
            $table->foreign('menu_page_id')
                ->references('id')
                ->on('system_menu_pages')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('system_menu_actions');
        Schema::connection('mysql_main')->dropIfExists('system_menu_pages');
        Schema::connection('mysql_main')->dropIfExists('users_roles');
    }
};
