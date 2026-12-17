<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('churches')) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            $fks = DB::select(
                'SELECT TABLE_NAME, CONSTRAINT_NAME
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE REFERENCED_TABLE_SCHEMA = DATABASE()
                   AND REFERENCED_TABLE_NAME = ?',
                ['churches']
            );

            foreach ($fks as $fk) {
                Schema::table($fk->TABLE_NAME, function (Blueprint $table) use ($fk) {
                    $table->dropForeign($fk->CONSTRAINT_NAME);
                });
            }
        }

        Schema::dropIfExists('churches');
    }

    public function down(): void
    {
        if (! Schema::hasTable('churches')) {
            Schema::create('churches', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('link_token', 64)->nullable()->unique();
                $table->string('status', 32)->default('active');
                $table->string('contact_email')->nullable();
                $table->string('contact_phone')->nullable();
                $table->text('address')->nullable();
                $table->unsignedBigInteger('created_user_id')->nullable();
                $table->unsignedBigInteger('updated_user_id')->nullable();
                $table->unsignedBigInteger('deleted_user_id')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }
};
