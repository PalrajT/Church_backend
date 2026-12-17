<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function connectionName(): string
    {
        return config('database.connections.mysql_main') ? 'mysql_main' : config('database.default');
    }

    public function up(): void
    {
        $connName = $this->connectionName();

        if (! Schema::connection($connName)->hasTable('system_menu_pages')) {
            Schema::connection($connName)->create('system_menu_pages', function (Blueprint $table) {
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
        }

        if (! Schema::connection($connName)->hasTable('system_menu_actions')) {
            Schema::connection($connName)->create('system_menu_actions', function (Blueprint $table) {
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
    }

    public function down(): void
    {
        $connName = $this->connectionName();
        Schema::connection($connName)->dropIfExists('system_menu_actions');
        Schema::connection($connName)->dropIfExists('system_menu_pages');
    }
};
