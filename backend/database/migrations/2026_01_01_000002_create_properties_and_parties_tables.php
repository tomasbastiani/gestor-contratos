<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['vivienda', 'comercial', 'cochera', 'oficina', 'otro'])->default('vivienda');
            $table->string('address_line');
            $table->string('unit', 50)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('province', 120)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'address_line']);
        });

        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->enum('kind', ['person', 'company'])->default('person');
            $table->string('full_name');
            $table->enum('document_type', ['DNI', 'CUIT', 'CUIL', 'PASAPORTE', 'otro'])->nullable();
            $table->string('document_number', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('address')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            // Único cuando el documento existe (NULL no colisiona en MySQL ni SQLite).
            $table->unique(['company_id', 'document_type', 'document_number']);
            $table->index(['company_id', 'full_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parties');
        Schema::dropIfExists('properties');
    }
};
