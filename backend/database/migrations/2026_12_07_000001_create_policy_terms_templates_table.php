<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('policy_terms_templates');
        Schema::connection('mysql_main')->create('policy_terms_templates', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('churches_id')->nullable()->index();
            $table->string('category', 32)->default('policy')->index(); // 'policy' | 'terms'
            $table->string('template_type', 64)->default('page_content');
            $table->string('name');
            $table->string('description')->nullable();
            $table->longText('content');
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_default')->default(false)->index();
            $table->string('status', 32)->default('active')->index();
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
        Schema::connection('mysql_main')->dropIfExists('policy_terms_templates');
    }
};
