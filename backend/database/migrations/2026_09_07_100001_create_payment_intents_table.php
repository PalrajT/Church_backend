<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_main')->dropIfExists('payment_intents');
        Schema::connection('mysql_main')->create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('churches_id')->nullable()->index();
            $table->unsignedInteger('child_id')->nullable()->index();
            $table->string('unique_reference', 64)->unique();
            $table->decimal('expected_amount', 10, 2);
            $table->string('currency', 3)->default('EUR');
            $table->decimal('handling_fee', 10, 2)->default(0);
            $table->decimal('service_charge', 10, 2)->default(0);
            $table->string('gateway')->default('stripe');
            $table->string('status')->default('created')->index();
            $table->string('gateway_transaction_id')->nullable()->index();
            $table->json('gateway_response')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('child_id')->references('id')->on('children')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_main')->dropIfExists('payment_intents');
    }
};
