<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('encounters', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('encounter_code', 40)->unique();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->restrictOnDelete();
            $table->string('hospital_registration_no', 100)->nullable()->index();
            $table->string('admission_no', 100)->nullable()->index();
            $table->date('visit_date')->index();
            $table->string('visit_date_bs', 20)->nullable();
            $table->date('discharge_date')->nullable();
            $table->string('discharge_date_bs', 20)->nullable();
            $table->string('department', 120)->nullable()->index();
            $table->string('doctor_name', 120)->nullable();
            $table->string('visit_type', 30)->default('opd')->index(); // opd, emergency, ipd, follow_up, diagnostic, other
            $table->string('status', 30)->default('active')->index(); // active, completed, discharged, cancelled
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['patient_id', 'visit_date'], 'idx_encounter_patient_date');
            $table->index(['hospital_id', 'hospital_registration_no'], 'idx_encounter_hosp_reg');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('encounters');
    }
};
