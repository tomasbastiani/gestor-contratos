<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upload_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('files_total')->default(0);
            $table->unsignedInteger('files_done')->default(0);
            $table->unsignedInteger('files_failed')->default(0);
            $table->string('status', 20)->default('processing'); // processing | done | done_with_errors
            $table->json('items')->nullable(); // [{name, contract_id, state, message}]
            $table->timestamps();
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->foreignId('upload_batch_id')->nullable()->after('responsible_user_id')->constrained()->nullOnDelete();
        });

        Schema::create('csv_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('file_path');
            $table->string('original_name')->nullable();
            $table->string('status', 15)->default('preview'); // preview | applied | rolled_back | failed
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_ok')->default(0);
            $table->unsignedInteger('rows_error')->default(0);
            $table->json('errors')->nullable();
            $table->json('created_ids')->nullable(); // contratos, inmuebles y personas creados (para rollback)
            $table->timestamps();
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->foreignId('csv_import_id')->nullable()->after('upload_batch_id')->constrained()->nullOnDelete();
        });

        Schema::create('access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contract_document_id')->nullable();
            $table->string('action', 30); // view_document | download_document | export
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('usage_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40)->index();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_events');
        Schema::dropIfExists('access_logs');
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('csv_import_id');
            $table->dropConstrainedForeignId('upload_batch_id');
        });
        Schema::dropIfExists('csv_imports');
        Schema::dropIfExists('upload_batches');
    }
};
