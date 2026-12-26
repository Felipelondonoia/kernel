<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Plan de una asignatura (grupo) para un corte. Sus actividades son las de la planilla (assessments).
        Schema::create('lesson_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_offering_id')->constrained()->restrictOnDelete();
            $table->foreignId('assessment_period_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('draft'); // draft | submitted | approved | returned
            $table->text('competencies')->nullable();
            $table->text('standards')->nullable();
            $table->text('dba')->nullable();
            $table->text('criteria')->nullable();
            $table->text('evidences')->nullable();
            $table->text('methodology')->nullable();
            $table->text('resources')->nullable();
            $table->json('performance_levels')->nullable();
            $table->foreignId('copied_from_id')->nullable()->constrained('lesson_plans')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_comment', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['subject_offering_id', 'assessment_period_id'], 'lesson_plans_offering_period_unique');
            $table->index(['institution_id', 'assessment_period_id', 'status']);
        });

        Schema::create('lesson_plan_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_plan_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('topics')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // Historial del flujo: creado, copiado, enviado, aprobado, devuelto, reabierto.
        Schema::create('lesson_plan_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_plan_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->string('comment', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('assessments', function (Blueprint $table) {
            $table->string('description', 1000)->nullable()->after('title');
            $table->foreignId('lesson_plan_unit_id')->nullable()->after('assessment_period_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assessments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lesson_plan_unit_id');
            $table->dropColumn('description');
        });
        Schema::dropIfExists('lesson_plan_events');
        Schema::dropIfExists('lesson_plan_units');
        Schema::dropIfExists('lesson_plans');
    }
};
