<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Participación docente: la identidad vive en `people`; la cuenta de acceso en `users`. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->unique()->constrained('people')->restrictOnDelete();
            $table->string('employee_code', 30);
            $table->date('hire_date')->nullable();
            $table->string('contract_type', 30);
            $table->string('specialty', 150)->nullable();
            $table->string('education_level', 50)->nullable();
            $table->decimal('max_weekly_hours', 4, 1)->nullable();
            $table->foreignId('main_campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->string('status', 30)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['institution_id', 'employee_code']);
            $table->index(['institution_id', 'status']);
        });

        // Idoneidad: asignaturas que el docente puede orientar.
        Schema::create('teacher_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['teacher_id', 'subject_id']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE teachers ADD CONSTRAINT teachers_hours_check CHECK (max_weekly_hours IS NULL OR (max_weekly_hours > 0 AND max_weekly_hours <= 60))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_subjects');
        Schema::dropIfExists('teachers');
    }
};
