<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('payment_errors');
        Schema::connection('mysql_main')->create('payment_errors', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('churches_id')->nullable()->index();
            $table->unsignedBigInteger('payment_intent_id')->nullable()->index();
            $table->unsignedInteger('child_id')->nullable()->index();
            $table->string('gateway')->nullable();
            $table->string('gateway_transaction_id')->nullable();
            $table->string('error_code')->nullable();
            $table->string('error_message')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamps();

            $table->foreign('payment_intent_id')->references('id')->on('payment_intents')->onDelete('set null');
            $table->foreign('child_id')->references('id')->on('children')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('payment_errors');
    }
};
