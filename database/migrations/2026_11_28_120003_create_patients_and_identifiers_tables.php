<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('patient_code', 40)->unique();
            $table->string('full_name')->index();
            $table->string('normalized_name')->index();
            $table->string('gender', 20)->default('unknown'); // male, female, other, unknown
            $table->date('date_of_birth')->nullable()->index();
            $table->string('dob_bs', 20)->nullable();
            $table->unsignedSmallInteger('age_years')->nullable();
            $table->string('phone', 30)->nullable()->index();
            $table->string('address')->nullable();
            $table->string('district', 80)->nullable()->index();
            $table->string('province', 80)->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone', 30)->nullable();
            $table->string('blood_group', 10)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('merged_into_patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('patient_identifiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('hospital_id')->nullable()->constrained('hospitals')->nullOnDelete();
            $table->string('identifier_type', 40)->index(); // hospital_reg_no, hospital_patient_id, national_id, citizenship_no, phone, other
            $table->string('identifier_value', 120)->index();
            $table->boolean('is_primary')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['identifier_type', 'identifier_value'], 'idx_patient_ident_type_val');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_identifiers');
        Schema::dropIfExists('patients');
    }
};
