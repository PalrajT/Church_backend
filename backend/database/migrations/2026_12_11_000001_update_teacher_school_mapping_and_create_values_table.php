<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::connection('mysql_main')->hasTable('teacher_school_mapping')) {
            Schema::connection('mysql_main')->table('teacher_school_mapping', function (Blueprint $table) {
                if (! Schema::connection('mysql_main')->hasColumn('teacher_school_mapping', 'question_type')) {
                    $table->unsignedInteger('question_type')->nullable()->default(2)->after('sacrament')->index();
                }
                if (! Schema::connection('mysql_main')->hasColumn('teacher_school_mapping', 'form_id')) {
                    $table->unsignedInteger('form_id')->nullable()->after('question_type');
                }
                if (! Schema::connection('mysql_main')->hasColumn('teacher_school_mapping', 'name')) {
                    $table->string('name')->nullable()->after('form_id');
                }
            });
        }

        if (! Schema::connection('mysql_main')->hasTable('teacher_school_mapping_values')) {
            Schema::connection('mysql_main')->create('teacher_school_mapping_values', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('teacher_school_mapping_id')->index();
                $table->string('value')->nullable();
                $table->unsignedInteger('school_list_id')->nullable()->index();
                $table->unsignedInteger('teacher_list_id')->nullable()->index();
                $table->unsignedInteger('baptism_church_list_id')->nullable()->index();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_other_option')->default(false);
                $table->boolean('is_child_home_schooled')->default(false);
                $table->string('status')->default('active')->index();
                $table->integer('created_user_id')->nullable();
                $table->integer('updated_user_id')->nullable();
                $table->integer('deleted_user_id')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable();

                $table->foreign('teacher_school_mapping_id', 'tsm_values_mapping_id_fk')
                    ->references('id')
                    ->on('teacher_school_mapping')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('teacher_school_mapping_values');

        if (Schema::connection('mysql_main')->hasTable('teacher_school_mapping')) {
            Schema::connection('mysql_main')->table('teacher_school_mapping', function (Blueprint $table) {
                $cols = array_filter(['question_type', 'form_id', 'name'], function ($col) {
                    return Schema::connection('mysql_main')->hasColumn('teacher_school_mapping', $col);
                });
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
