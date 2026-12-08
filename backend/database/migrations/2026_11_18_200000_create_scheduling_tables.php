<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Programación académica: aulas, disponibilidad docente y horario semanal recurrente.
 * El horario cuelga de la oferta (asignatura en un grupo), no del docente: si el docente
 * cambia, el horario se conserva y se valida que el nuevo docente no tenga choques.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classrooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 100);
            $table->string('classroom_type', 30)->default('classroom');
            $table->unsignedSmallInteger('capacity');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['campus_id', 'code']);
            $table->index(['institution_id', 'is_active']);
        });

        Schema::table('academic_groups', function (Blueprint $table) {
            // Aula habitual del grupo: valor sugerido al programar sus clases.
            $table->foreignId('classroom_id')->nullable()->after('shift_id')->constrained('classrooms')->nullOnDelete();
        });

        Schema::create('teacher_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();

            $table->index(['teacher_id', 'weekday']);
        });

        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_offering_id')->constrained()->restrictOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->date('valid_from');
            $table->date('valid_to');
            $table->string('status', 30)->default('active');
            $table->boolean('is_override')->default(false);
            $table->string('override_reason', 500)->nullable();
            $table->foreignId('override_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['subject_offering_id', 'status']);
            $table->index(['classroom_id', 'weekday', 'status']);
            $table->index(['institution_id', 'weekday', 'status']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE classrooms ADD CONSTRAINT classrooms_capacity_check CHECK (capacity > 0)');
            DB::statement('ALTER TABLE teacher_availabilities ADD CONSTRAINT teacher_availabilities_check CHECK (weekday BETWEEN 1 AND 7 AND end_time > start_time)');
            DB::statement('ALTER TABLE schedules ADD CONSTRAINT schedules_time_check CHECK (weekday BETWEEN 1 AND 7 AND end_time > start_time AND valid_to >= valid_from)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
        Schema::dropIfExists('teacher_availabilities');
        Schema::table('academic_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('classroom_id');
        });
        Schema::dropIfExists('classrooms');
    }
};
