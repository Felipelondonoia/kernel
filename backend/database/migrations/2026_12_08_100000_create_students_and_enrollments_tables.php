<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estudiantes y matrículas (base mínima para calificaciones).
 * La identidad vive en `people`; la matrícula es por periodo y conserva el historial:
 * las notas cuelgan de la inscripción a la asignatura, no del grupo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->unique()->constrained('people')->restrictOnDelete();
            $table->string('student_code', 30);
            $table->date('admission_date')->nullable();
            $table->string('status', 30)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['institution_id', 'student_code']);
            $table->index(['institution_id', 'status']);
        });

        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 30)->default('enrolled');
            $table->date('enrolled_at');
            $table->date('withdrawn_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'academic_period_id']);
            $table->index(['academic_group_id', 'status']);
        });

        Schema::create('student_subject_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_offering_id')->constrained()->restrictOnDelete();
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->unique(['enrollment_id', 'subject_offering_id'], 'sse_enrollment_offering_unique');
            $table->index(['subject_offering_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_subject_enrollments');
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('students');
    }
};
