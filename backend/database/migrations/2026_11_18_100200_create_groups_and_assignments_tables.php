<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_level_id')->constrained()->restrictOnDelete();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('shift_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 80);
            $table->unsignedSmallInteger('capacity');
            $table->foreignId('homeroom_teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['academic_period_id', 'campus_id', 'code']);
            $table->index(['institution_id', 'academic_period_id', 'is_active'], 'academic_groups_scope_index');
            $table->index('academic_level_id');
        });

        // Oferta: una asignatura dictada en un grupo durante un periodo.
        Schema::create('subject_offerings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('weekly_hours', 4, 1);
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->unique(['academic_group_id', 'subject_id']);
            $table->index(['academic_period_id', 'status']);
        });

        // Asignación docente con historial: una reasignación cierra la anterior en lugar de borrarla.
        Schema::create('teaching_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_offering_id')->constrained()->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained()->restrictOnDelete();
            $table->string('role', 30)->default('lead');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->decimal('assigned_hours', 4, 1);
            $table->string('status', 30)->default('active');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['teacher_id', 'status']);
            $table->index(['subject_offering_id', 'status']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE academic_groups ADD CONSTRAINT academic_groups_capacity_check CHECK (capacity > 0)');
            DB::statement('ALTER TABLE subject_offerings ADD CONSTRAINT subject_offerings_hours_check CHECK (weekly_hours > 0 AND weekly_hours <= 40)');
            DB::statement('ALTER TABLE teaching_assignments ADD CONSTRAINT teaching_assignments_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');
            // Integridad: como máximo un docente titular activo por oferta.
            DB::statement("ALTER TABLE teaching_assignments ADD COLUMN active_lead_offering_id BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'active' AND role = 'lead', subject_offering_id, NULL)) VIRTUAL");
            DB::statement('CREATE UNIQUE INDEX teaching_assignments_one_active_lead ON teaching_assignments (active_lead_offering_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_assignments');
        Schema::dropIfExists('subject_offerings');
        Schema::dropIfExists('academic_groups');
    }
};
