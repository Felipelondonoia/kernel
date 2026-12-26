<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mis clases (modo clase): la sesión real de una clase del horario en una fecha,
 * su asistencia, las novedades de los estudiantes y el diario de campo con la tarea.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_offering_id')->constrained()->restrictOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained()->nullOnDelete();
            $table->date('session_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('topic', 255)->nullable();
            $table->text('diary')->nullable();
            $table->text('homework')->nullable();
            $table->date('homework_due_on')->nullable();
            $table->foreignId('assessment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('attendance_taken_at')->nullable();
            $table->foreignId('attendance_taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['subject_offering_id', 'session_date', 'start_time'], 'class_sessions_offering_date_start_unique');
            $table->index(['institution_id', 'session_date']);
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_subject_enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->string('note', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['class_session_id', 'student_subject_enrollment_id'], 'attendance_records_session_sse_unique');
            $table->index(['student_id', 'status']);
        });

        Schema::create('class_session_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->string('description', 500)->nullable();
            $table->foreignId('student_observation_id')->nullable()->constrained()->nullOnDelete();
            // Identificador generado en el dispositivo: evita duplicados al sincronizar sin conexión.
            $table->uuid('client_uuid')->nullable()->unique();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_session_notes');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('class_sessions');
    }
};
