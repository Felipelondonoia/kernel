<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Calificaciones: escala parametrizable con desempeños, cortes evaluativos ponderados,
 * actividades evaluativas por asignatura y corte, notas con historial y solicitudes de cambio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_scales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->decimal('min_score', 6, 2);
            $table->decimal('max_score', 6, 2);
            $table->decimal('passing_score', 6, 2);
            $table->unsignedTinyInteger('decimals')->default(1);
            $table->string('rounding_mode', 20)->default('half_up');
            $table->boolean('is_default')->default(true);
            $table->timestamps();
        });

        Schema::create('grading_scale_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grading_scale_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->decimal('min_score', 6, 2);
            $table->decimal('max_score', 6, 2);
            $table->unsignedTinyInteger('sort_order');
            $table->timestamps();
        });

        // Cortes evaluativos del periodo (p. ej. cuatro bimestres de 25 %).
        Schema::create('assessment_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->unsignedTinyInteger('sequence');
            $table->decimal('weight', 5, 2);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['academic_period_id', 'sequence']);
        });

        // Actividades evaluativas de una asignatura en un corte.
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_offering_id')->constrained()->restrictOnDelete();
            $table->foreignId('assessment_period_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->string('category', 20)->nullable();
            $table->decimal('weight', 5, 2);
            $table->date('due_date')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['subject_offering_id', 'assessment_period_id'], 'assessments_offering_period_index');
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_subject_enrollment_id')->constrained()->restrictOnDelete();
            $table->decimal('score', 6, 2)->nullable();
            $table->string('comment', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['assessment_id', 'student_subject_enrollment_id'], 'grades_assessment_sse_unique');
            $table->index('student_subject_enrollment_id');
        });

        // Historial inmutable de cada cambio de nota.
        Schema::create('grade_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_id')->constrained()->restrictOnDelete();
            $table->decimal('old_score', 6, 2)->nullable();
            $table->decimal('new_score', 6, 2)->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('grade_change_request_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Cambios extraordinarios sobre cortes cerrados: requieren aprobación.
        Schema::create('grade_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('assessment_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_subject_enrollment_id')->constrained()->restrictOnDelete();
            $table->decimal('current_score', 6, 2)->nullable();
            $table->decimal('requested_score', 6, 2);
            $table->string('reason', 1000);
            $table->string('status', 20)->default('pending');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_notes', 1000)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE grading_scales ADD CONSTRAINT grading_scales_range_check CHECK (min_score < max_score AND passing_score BETWEEN min_score AND max_score AND decimals <= 3)');
            DB::statement('ALTER TABLE assessment_periods ADD CONSTRAINT assessment_periods_check CHECK (weight > 0 AND weight <= 100 AND ends_on >= starts_on)');
            DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_weight_check CHECK (weight > 0 AND weight <= 100)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_change_requests');
        Schema::dropIfExists('grade_histories');
        Schema::dropIfExists('grades');
        Schema::dropIfExists('assessments');
        Schema::dropIfExists('assessment_periods');
        Schema::dropIfExists('grading_scale_levels');
        Schema::dropIfExists('grading_scales');
    }
};
