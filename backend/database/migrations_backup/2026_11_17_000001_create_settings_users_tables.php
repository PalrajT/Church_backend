<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('churches', function (Blueprint $table) { $table->id(); $table->foreignId('church_id')->nullable()->index(); $table->string('name')->nullable(); $table->timestamps(); $table->softDeletes(); });
        foreach (['roles', 'types'] as $name) Schema::create($name, function (Blueprint $table) { $table->id(); $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete(); $table->string('name'); $table->timestamps(); $table->softDeletes(); $table->index('church_id'); });
        Schema::create('users_list', function (Blueprint $table) { $table->id(); $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete(); $table->string('first_name', 100); $table->string('last_name', 100); $table->string('username', 50); $table->string('email'); $table->string('password'); $table->foreignId('role_id')->constrained('roles')->restrictOnDelete(); $table->foreignId('type_id')->constrained('types')->restrictOnDelete(); $table->enum('status', ['active', 'inactive'])->default('active'); $table->timestamps(); $table->softDeletes(); $table->unique(['church_id', 'username']); $table->unique(['church_id', 'email']); });
        Schema::create('revoked_tokens', function (Blueprint $table) { $table->id(); $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete(); $table->unsignedBigInteger('user_id'); $table->timestamps(); $table->index(['church_id', 'user_id']); });
        Schema::create('audits', function (Blueprint $table) { $table->id(); $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete(); $table->unsignedBigInteger('user_id')->nullable(); $table->string('action'); $table->unsignedBigInteger('target_id'); $table->timestamps(); $table->index(['church_id', 'target_id']); });
    }
    public function down(): void { foreach (['audits', 'revoked_tokens', 'users_list', 'types', 'roles', 'churches'] as $table) Schema::dropIfExists($table); }
};
