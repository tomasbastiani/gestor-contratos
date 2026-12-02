<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parent_contract_id')->nullable()->constrained('contracts')->nullOnDelete();
            $table->string('relation', 20)->default('original'); // original | addendum | renewal
            $table->string('contract_type', 20)->nullable(); // vivienda | comercial | cochera | otro
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();

            // Fechas
            $table->date('signed_date')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable()->index();
            $table->unsignedSmallInteger('duration_months')->nullable();

            // Alquiler
            $table->decimal('rent_amount', 14, 2)->nullable();
            $table->string('rent_currency', 3)->nullable(); // ARS | USD
            $table->unsignedTinyInteger('payment_day')->nullable();
            $table->text('payment_method_text')->nullable();

            // Ajuste
            $table->string('adjustment_type', 30)->nullable(); // none | index | fixed_pct | fixed_amount_schedule | other
            $table->string('adjustment_index', 20)->nullable(); // ICL | IPC | CVS | CER | UVA | casa_propia | otro
            $table->unsignedSmallInteger('adjustment_frequency_months')->nullable();
            $table->decimal('adjustment_pct', 8, 4)->nullable();
            $table->text('adjustment_text')->nullable();
            $table->date('first_adjustment_date')->nullable();

            // Depósito
            $table->decimal('deposit_amount', 14, 2)->nullable();
            $table->string('deposit_currency', 3)->nullable();
            $table->text('deposit_return_text')->nullable();

            // Garantía
            $table->string('guarantee_type', 30)->nullable();
            $table->text('guarantee_text')->nullable();
            $table->string('insurance_policy_number', 60)->nullable();
            $table->date('insurance_end_date')->nullable();

            // Rescisión y preaviso
            $table->text('early_termination_text')->nullable();
            $table->unsignedSmallInteger('notice_days')->nullable();
            $table->text('early_termination_penalty_text')->nullable();

            // Otros
            $table->text('late_interest_text')->nullable();
            $table->text('expenses_text')->nullable();
            $table->string('jurisdiction')->nullable();
            $table->text('renewal_text')->nullable();
            $table->text('special_clauses_text')->nullable();

            // Extracción
            $table->string('schema_version', 10)->nullable();
            $table->string('extractor_driver', 20)->nullable();
            $table->string('extractor_version', 60)->nullable();
            $table->decimal('overall_confidence', 4, 3)->nullable();
            $table->unsignedInteger('ai_tokens_in')->nullable();
            $table->unsignedInteger('ai_tokens_out')->nullable();
            $table->text('extraction_error')->nullable();
            $table->json('extraction_warnings')->nullable();
            $table->boolean('requires_manual_entry')->default(false);

            $table->timestamp('activated_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('terminated_at')->nullable();
            $table->text('termination_reason')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('contract_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20); // locador | locatario | garante | apoderado | administrador
            $table->boolean('signer')->default(true);
            $table->timestamps();
            $table->unique(['contract_id', 'party_id', 'role']);
        });

        Schema::create('contract_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->default('contract'); // contract | addendum | insurance | other
            $table->string('original_name');
            $table->string('path')->nullable(); // null si el owner eliminó el PDF
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('sha256', 64)->index();
            $table->unsignedSmallInteger('pages')->nullable();
            $table->boolean('has_text')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('file_deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('document_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('page_number');
            $table->longText('text')->nullable();
            $table->boolean('needs_ocr')->default(false);
            $table->timestamps();
            $table->unique(['contract_document_id', 'page_number']);
        });

        Schema::create('assertions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contract_document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('field', 80);
            $table->json('value')->nullable();
            $table->text('value_display')->nullable();
            $table->unsignedSmallInteger('page_number')->nullable();
            $table->string('quote', 400)->nullable();
            $table->boolean('quote_verified')->default(false);
            $table->decimal('confidence', 4, 3)->default(0);
            $table->string('source', 10)->default('ai'); // ai | rule | user
            $table->string('status', 12)->default('suggested'); // suggested | validated | corrected | rejected
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->json('previous_value')->nullable();
            $table->timestamps();
            $table->index(['contract_id', 'field']);
        });

        Schema::create('rent_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3);
            $table->date('valid_from');
            $table->string('reason', 12); // initial | adjustment | addendum | manual
            $table->string('index_name', 20)->nullable();
            $table->decimal('index_from_value', 18, 6)->nullable();
            $table->decimal('index_to_value', 18, 6)->nullable();
            $table->decimal('pct_applied', 10, 4)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('contract_event_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contract_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // end_of_contract | notice_deadline | adjustment_due | insurance_expiry | deposit_return
            $table->date('due_date')->index();
            $table->string('title');
            $table->json('details')->nullable();
            $table->string('status', 10)->default('pending'); // pending | done | dismissed
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['contract_id', 'type', 'status']);
        });

        Schema::create('event_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->integer('offset_days');
            $table->string('channel', 10); // mail | database
            $table->boolean('late')->default(false);
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->unique(['contract_event_id', 'user_id', 'offset_days', 'channel'], 'event_notifications_unique');
        });

        Schema::create('contract_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('contract_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('comment')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE document_pages ADD FULLTEXT document_pages_text_fulltext (text)');
            DB::statement('ALTER TABLE contracts ADD FULLTEXT contracts_text_fulltext (adjustment_text, guarantee_text, special_clauses_text, expenses_text, jurisdiction)');
        }
    }

    public function down(): void
    {
        foreach (['contract_status_history', 'contract_notes', 'event_notifications', 'contract_events', 'rent_history', 'assertions', 'document_pages', 'contract_documents', 'contract_parties', 'contracts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
