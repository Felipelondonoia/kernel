<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Requisitos (documentos) que la familia sube en la pre-matrícula; por grado o para todos.
        Schema::create('admission_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('description', 300)->nullable();
            $table->json('level_ids')->nullable();
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['institution_id', 'is_active']);
        });

        // Aspirantes nuevos: pre-matrícula en línea sin cuenta (código de seguimiento + clave secreta).
        Schema::create('applicants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_level_id')->constrained()->restrictOnDelete();
            $table->string('code', 20)->unique();
            $table->string('token_hash', 64);
            $table->string('status', 20)->default('submitted');
            $table->string('document_type', 10);
            $table->string('document_number', 30);
            $table->string('first_name', 80);
            $table->string('middle_name', 80)->nullable();
            $table->string('last_name', 80);
            $table->string('second_last_name', 80)->nullable();
            $table->date('birth_date');
            $table->string('sex', 1)->nullable();
            $table->string('address', 200)->nullable();
            $table->string('previous_school', 150)->nullable();
            $table->string('health_insurer', 100)->nullable();
            $table->boolean('has_disability')->default(false);
            $table->text('family_notes')->nullable();
            $table->string('guardian_document_type', 10);
            $table->string('guardian_document_number', 30);
            $table->string('guardian_first_name', 80);
            $table->string('guardian_last_name', 80);
            $table->string('guardian_relationship', 30);
            $table->string('guardian_email', 150);
            $table->string('guardian_mobile', 30);
            $table->timestamp('consent_at')->useCurrent();
            $table->dateTime('interview_at')->nullable();
            $table->string('interview_place', 150)->nullable();
            $table->text('interview_notes')->nullable();
            $table->foreignId('interviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['academic_period_id', 'document_type', 'document_number'], 'applicants_period_document_unique');
            $table->index(['institution_id', 'academic_period_id', 'status']);
        });

        Schema::create('applicant_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_requirement_id')->constrained()->restrictOnDelete();
            $table->string('file_path');
            $table->string('file_name', 200);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->string('status', 20)->default('pending');
            $table->string('comment', 300)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['applicant_id', 'admission_requirement_id'], 'applicant_documents_unique');
        });

        Schema::create('applicant_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_id')->constrained()->cascadeOnDelete();
            $table->string('action', 30);
            $table->string('comment', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        // Renovación de estudiantes antiguos para el año siguiente.
        Schema::create('renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_enrollment_id')->constrained('enrollments')->restrictOnDelete();
            $table->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_level_id')->constrained('academic_levels')->restrictOnDelete();
            $table->foreignId('proposed_level_id')->nullable()->constrained('academic_levels')->restrictOnDelete();
            $table->string('promotion', 20);
            $table->unsignedTinyInteger('failing_subjects')->default(0);
            $table->string('status', 20)->default('pending');
            $table->foreignId('family_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('family_confirmed_at')->nullable();
            $table->string('decline_reason', 300)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'academic_period_id']);
            $table->index(['institution_id', 'academic_period_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('renewals');
        Schema::dropIfExists('applicant_events');
        Schema::dropIfExists('applicant_documents');
        Schema::dropIfExists('applicants');
        Schema::dropIfExists('admission_requirements');
    }
};
