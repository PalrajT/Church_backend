<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('receipts');
        Schema::connection('mysql_main')->create('receipts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('payment_intent_id')->nullable()->index();
            $table->unsignedInteger('churches_id')->nullable();
            $table->unsignedInteger('child_id')->nullable();
            $table->string('uuid')->unique();
            $table->string('contribution_token')->nullable()->unique();
            $table->string('email')->index();
            $table->decimal('amount', 8, 2)->default(0);
            $table->decimal('base_amount', 8, 2)->nullable();
            $table->decimal('service_charge', 8, 2)->nullable();
            $table->string('payment_type')->index();
            $table->string('payment_gateway')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('gateway_reference')->nullable();
            $table->string('status')->default('completed');
            $table->dateTime('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_voluntary')->default(true);
            $table->integer('created_user_id')->nullable();
            $table->integer('updated_user_id')->nullable();
            $table->integer('deleted_user_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();

            $table->foreign('child_id')->references('id')->on('children')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('receipts');
    }
};
