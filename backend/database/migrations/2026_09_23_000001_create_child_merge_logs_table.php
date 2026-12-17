<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('child_merge_logs');
        Schema::connection('mysql_main')->create('child_merge_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('churches_id')->nullable()->index();
            $table->unsignedInteger('keep_child_id')->index();
            $table->json('removed_child_ids')->nullable();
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
        Schema::connection('mysql_main')->dropIfExists('child_merge_logs');
    }
};
