<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('cuit', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('timezone', 64)->default('America/Argentina/Buenos_Aires');
            $table->boolean('ai_enabled')->default(false);
            $table->json('alert_settings')->nullable();
            $table->json('critical_fields')->nullable();
            $table->boolean('agents_see_only_assigned')->default(false);
            $table->decimal('validate_all_threshold', 3, 2)->default(0.85);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->enum('role', ['owner', 'agent'])->default('agent');
            $table->boolean('is_active')->default(true);
            $table->boolean('daily_digest')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('companies');
    }
};
