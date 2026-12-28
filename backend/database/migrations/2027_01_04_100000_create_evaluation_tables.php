<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Evaluar: rúbricas, entregas de los estudiantes, pruebas en línea, recuperaciones y notas homologadas.
 * Las rúbricas y las pruebas producen la nota de una actividad de la planilla; recuperaciones y homologaciones
 * reemplazan la nota de un corte sin borrar las notas originales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessments', function (Blueprint $table) {
            $table->boolean('accepts_submissions')->default(false)->after('description');
        });
        Schema::table('grading_scales', function (Blueprint $table) {
            // Tope de la nota de un corte tras recuperar; null = sin tope (vale la nota de la recuperación si es mayor).
            $table->decimal('recovery_cap', 6, 2)->nullable()->after('passing_score');
        });
        DB::table('grading_scales')->update(['recovery_cap' => DB::raw('passing_score')]);

        Schema::create('rubrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            // null = rúbrica de la biblioteca del docente; con valor = copia aplicada a una actividad.
            $table->foreignId('assessment_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('description', 1000)->nullable();
            $table->json('levels'); // [{name, score}]
            $table->timestamps();
        });
        Schema::create('rubric_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rubric_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->decimal('weight', 5, 2);
            $table->json('descriptors'); // un texto por nivel, en el orden de rubrics.levels
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('rubric_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rubric_criterion_id')->constrained('rubric_criteria')->cascadeOnDelete();
            $table->foreignId('student_subject_enrollment_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('level_index');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['rubric_criterion_id', 'student_subject_enrollment_id'], 'rubric_scores_criterion_sse_unique');
        });

        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_subject_enrollment_id')->constrained()->restrictOnDelete();
            $table->text('body')->nullable(); // cifrado
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_mime', 120)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->boolean('is_late')->default(false);
            $table->unsignedSmallInteger('versions')->default(1);
            $table->text('feedback')->nullable(); // cifrado
            $table->foreignId('feedback_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('feedback_at')->nullable();
            $table->timestamps();
            $table->unique(['assessment_id', 'student_subject_enrollment_id'], 'submissions_assessment_sse_unique');
        });

        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('instructions', 1000)->nullable();
            $table->unsignedSmallInteger('time_limit_minutes')->nullable();
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->boolean('shuffle_questions')->default(true);
            $table->boolean('shuffle_options')->default(true);
            $table->boolean('show_results')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // single, true_false, short
            $table->text('prompt');
            $table->json('options')->nullable(); // [{text, correct}]
            $table->json('accepted_answers')->nullable(); // respuestas cortas válidas
            $table->decimal('points', 5, 2)->default(1);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_subject_enrollment_id')->constrained()->restrictOnDelete();
            $table->json('layout'); // variante del estudiante: orden de preguntas y de opciones
            $table->json('answers')->nullable();
            $table->json('points')->nullable(); // puntos por pregunta (automáticos o revisados)
            $table->decimal('score', 6, 2)->nullable();
            $table->string('status', 20)->default('in_progress'); // in_progress, submitted
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('deadline_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['quiz_id', 'student_subject_enrollment_id'], 'quiz_attempts_quiz_sse_unique');
        });

        Schema::create('recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_subject_enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('assessment_period_id')->constrained()->restrictOnDelete();
            $table->decimal('original_score', 6, 2);
            $table->string('activity', 1000);
            $table->date('due_date')->nullable();
            $table->decimal('score', 6, 2)->nullable(); // nota de la actividad de recuperación
            $table->decimal('result_score', 6, 2)->nullable(); // nota del corte tras aplicar la regla
            $table->string('status', 20)->default('pending'); // pending, graded
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('graded_at')->nullable();
            $table->timestamps();
            $table->unique(['student_subject_enrollment_id', 'assessment_period_id'], 'recoveries_sse_period_unique');
        });

        Schema::create('grade_homologations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_subject_enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('assessment_period_id')->constrained()->restrictOnDelete();
            $table->decimal('score', 6, 2);
            $table->string('origin_institution', 200);
            $table->string('support', 300);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_subject_enrollment_id', 'assessment_period_id'], 'homologations_sse_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_homologations');
        Schema::dropIfExists('recoveries');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quiz_questions');
        Schema::dropIfExists('quizzes');
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('rubric_scores');
        Schema::dropIfExists('rubric_criteria');
        Schema::dropIfExists('rubrics');
        Schema::table('grading_scales', fn (Blueprint $t) => $t->dropColumn('recovery_cap'));
        Schema::table('assessments', fn (Blueprint $t) => $t->dropColumn('accepts_submissions'));
    }
};
