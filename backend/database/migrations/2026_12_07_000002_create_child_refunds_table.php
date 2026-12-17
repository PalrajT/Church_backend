<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('child_refunds');
        Schema::connection('mysql_main')->create('child_refunds', function (Blueprint $table) {
            $table->increments('id');
            $table->string('uuid')->unique();
            $table->unsignedInteger('churches_id')->nullable()->index();
            $table->unsignedInteger('child_id')->nullable()->index();
            $table->unsignedInteger('receipt_id')->nullable()->index();
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('refund_method', 64)->default('manual');
            $table->string('gateway_refund_id')->nullable()->index();
            $table->text('reason')->nullable();
            $table->string('status', 32)->default('completed')->index();
            $table->dateTime('refunded_at')->nullable();
            $table->integer('created_user_id')->nullable();
            $table->integer('updated_user_id')->nullable();
            $table->integer('deleted_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();

            $table->foreign('child_id')->references('id')->on('children')->onDelete('set null');
            $table->foreign('receipt_id')->references('id')->on('receipts')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('child_refunds');
    }
};
