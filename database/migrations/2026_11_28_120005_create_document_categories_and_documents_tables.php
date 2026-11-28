<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->string('parent_group', 40)->default('other')->index(); // billing, laboratory, imaging, clinical, other
            $table->text('description')->nullable();
            $table->json('keywords')->nullable();
            $table->string('color', 30)->default('gray');
            $table->string('icon', 60)->default('heroicon-o-document-text');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('document_code', 40)->unique();
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->foreignId('hospital_id')->nullable()->constrained('hospitals')->nullOnDelete();
            $table->foreignId('encounter_id')->nullable()->constrained('encounters')->nullOnDelete();
            $table->foreignId('document_category_id')->nullable()->constrained('document_categories')->nullOnDelete();
            $table->string('title');
            $table->date('document_date')->nullable()->index();
            $table->string('document_date_bs', 20)->nullable();
            $table->string('extracted_date_text', 100)->nullable();
            $table->string('bill_number', 100)->nullable()->index();
            $table->string('receipt_number', 100)->nullable()->index();
            $table->string('report_number', 100)->nullable()->index();
            $table->string('registration_number', 100)->nullable()->index();
            $table->decimal('total_amount', 12, 2)->nullable();
            $table->string('currency', 10)->default('NPR');
            $table->string('processing_status', 30)->default('pending')->index(); // pending, processing, awaiting_verification, verified, failed, rejected
            $table->string('verification_status', 30)->default('unverified')->index(); // unverified, verified, rejected
            $table->decimal('classification_confidence', 5, 2)->nullable();
            $table->string('source_type', 30)->default('upload'); // upload, camera, pdf, batch
            $table->text('notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->date('retention_until')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['patient_id', 'document_date'], 'idx_doc_patient_date');
            $table->index(['encounter_id', 'document_date'], 'idx_doc_encounter_date');
        });

        Schema::create('document_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('version_type', 30)->index(); // original, processed, print_ready, thumbnail
            $table->string('disk', 30)->default('private');
            $table->string('file_path');
            $table->string('original_filename')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('sha256_hash', 64)->nullable()->index();
            $table->json('processing_metadata')->nullable();
            $table->boolean('is_current')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['document_id', 'version_type', 'is_current'], 'idx_doc_file_current');
        });

        Schema::create('document_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedSmallInteger('page_number')->default(1);
            $table->foreignId('original_file_id')->nullable()->constrained('document_files')->nullOnDelete();
            $table->foreignId('processed_file_id')->nullable()->constrained('document_files')->nullOnDelete();
            $table->foreignId('print_ready_file_id')->nullable()->constrained('document_files')->nullOnDelete();
            $table->longText('ocr_text')->nullable();
            $table->decimal('confidence', 5, 2)->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'page_number'], 'uq_doc_page_num');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_pages');
        Schema::dropIfExists('document_files');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('document_categories');
    }
};
