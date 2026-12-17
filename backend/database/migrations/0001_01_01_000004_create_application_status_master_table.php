<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('application_status_master')) {
            Schema::create('application_status_master', function (Blueprint $table) {
                $table->unsignedInteger('application_status_id')->primary();
                $table->string('application_status_name', 100)->nullable();
                $table->dateTime('created_date')->nullable();
                $table->unsignedInteger('created_user')->nullable();
                $table->dateTime('updated_date')->nullable();
                $table->unsignedInteger('updated_user')->nullable();
                $table->tinyInteger('is_deleted')->default(0)->comment('1-deleted, 2- archieved');
                $table->dateTime('deleted_date')->nullable();
                $table->unsignedInteger('deleted_user')->nullable();
            });
        } else {
            $pk = DB::select("SHOW INDEX FROM `application_status_master` WHERE Key_name = 'PRIMARY'");
            if (empty($pk)) {
                DB::statement('ALTER TABLE `application_status_master` ADD PRIMARY KEY (`application_status_id`)');
            }
        }

        if (DB::table('application_status_master')->count() === 0) {
            $now = now()->format('Y-m-d H:i:s');
            DB::table('application_status_master')->insert([
                ['application_status_id' => 1, 'application_status_name' => 'Incomplete', 'created_date' => $now, 'is_deleted' => 0],
                ['application_status_id' => 2, 'application_status_name' => 'Submitted', 'created_date' => $now, 'is_deleted' => 0],
                ['application_status_id' => 3, 'application_status_name' => 'Completed', 'created_date' => $now, 'is_deleted' => 1],
                ['application_status_id' => 4, 'application_status_name' => 'Pre-approved', 'created_date' => $now, 'is_deleted' => 1],
                ['application_status_id' => 5, 'application_status_name' => 'Approved', 'created_date' => $now, 'is_deleted' => 0],
                ['application_status_id' => 6, 'application_status_name' => 'Rejected', 'created_date' => $now, 'is_deleted' => 1],
                ['application_status_id' => 7, 'application_status_name' => 'Withdrawn', 'created_date' => $now, 'is_deleted' => 1],
                ['application_status_id' => 8, 'application_status_name' => 'Waiting list', 'created_date' => $now, 'is_deleted' => 1],
                ['application_status_id' => 9, 'application_status_name' => 'Refunded', 'created_date' => $now, 'is_deleted' => 1],
                ['application_status_id' => 10, 'application_status_name' => 'Notpaid Waitinglist', 'created_date' => $now, 'is_deleted' => 1],
                ['application_status_id' => 21, 'application_status_name' => 'Sent', 'created_date' => $now, 'is_deleted' => 0],
                ['application_status_id' => 22, 'application_status_name' => 'Re-Sent', 'created_date' => $now, 'is_deleted' => 0],
                ['application_status_id' => 23, 'application_status_name' => 'Completed', 'created_date' => $now, 'is_deleted' => 0],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('application_status_master');
    }
};
