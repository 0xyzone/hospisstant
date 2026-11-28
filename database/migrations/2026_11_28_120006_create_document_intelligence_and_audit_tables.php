<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_ocr_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('provider', 40)->index(); // google_vision, azure_di, tesseract, gemini_ai, manual
            $table->longText('raw_text')->nullable();
            $table->longText('raw_payload')->nullable();
            $table->string('language_detected', 30)->nullable();
            $table->decimal('overall_confidence', 5, 2)->nullable();
            $table->string('status', 30)->default('completed'); // completed, failed
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('document_extractions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('ocr_result_id')->nullable()->constrained('document_ocr_results')->nullOnDelete();
            $table->json('extracted_data')->nullable();
            $table->json('field_confidences')->nullable();
            $table->json('low_confidence_fields')->nullable();
            $table->foreignId('suggested_category_id')->nullable()->constrained('document_categories')->nullOnDelete();
            $table->foreignId('suggested_patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->foreignId('suggested_hospital_id')->nullable()->constrained('hospitals')->nullOnDelete();
            $table->foreignId('suggested_encounter_id')->nullable()->constrained('encounters')->nullOnDelete();
            $table->json('patient_match_candidates')->nullable();
            $table->json('encounter_match_candidates')->nullable();
            $table->json('user_corrections')->nullable();
            $table->boolean('is_confirmed')->default(false)->index();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('document_relationships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('related_document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('encounter_id')->nullable()->constrained('encounters')->nullOnDelete();
            $table->string('relationship_type', 40)->default('same_encounter'); // same_encounter, follow_up, supporting_report, billing_pair, manual
            $table->decimal('confidence_score', 5, 2)->default(0);
            $table->json('match_reasons')->nullable();
            $table->string('status', 20)->default('suggested')->index(); // suggested, confirmed, rejected
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['source_document_id', 'related_document_id'], 'uq_doc_rel_pair');
        });

        Schema::create('document_processing_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('job_type', 40)->index(); // image_enhance, ocr, ai_extract, relationship_match, pdf_generate
            $table->string('status', 20)->default('queued')->index(); // queued, running, completed, failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });

        Schema::create('document_processing_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('job_id')->nullable()->constrained('document_processing_jobs')->nullOnDelete();
            $table->string('step', 60);
            $table->string('level', 20)->default('info'); // info, warning, error
            $table->text('message');
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 80)->index();
            $table->string('auditable_type')->nullable()->index();
            $table->unsignedBigInteger('auditable_id')->nullable()->index();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('group', 40)->default('general')->index();
            $table->boolean('is_encrypted')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('document_processing_logs');
        Schema::dropIfExists('document_processing_jobs');
        Schema::dropIfExists('document_relationships');
        Schema::dropIfExists('document_extractions');
        Schema::dropIfExists('document_ocr_results');
    }
};
