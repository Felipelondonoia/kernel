<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ficha única del estudiante: acudientes, perfil sensible (salud y contexto, cifrado),
 * observador y motivo de retiro de la matrícula.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('previous_school', 150)->nullable()->after('admission_date');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->string('withdrawal_reason', 500)->nullable()->after('withdrawn_at');
        });

        // Un acudiente es una persona; puede estar vinculado a varios estudiantes (hermanos).
        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->unique()->constrained('people')->restrictOnDelete();
            $table->string('occupation', 120)->nullable();
            $table->string('workplace', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('student_guardian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained()->restrictOnDelete();
            $table->string('relationship', 30);
            $table->boolean('is_primary')->default(false);
            $table->boolean('lives_with_student')->default(false);
            $table->boolean('can_pick_up')->default(true);
            $table->boolean('is_financial_responsible')->default(false);
            $table->timestamps();

            $table->unique(['student_id', 'guardian_id']);
        });

        // Datos sensibles (Ley 1581, art. 5): los campos de texto de salud se guardan cifrados.
        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('blood_type', 3)->nullable();
            $table->string('health_insurer', 120)->nullable();
            $table->text('medical_conditions')->nullable();
            $table->text('allergies')->nullable();
            $table->text('medications')->nullable();
            $table->boolean('has_disability')->default(false);
            $table->text('support_needs')->nullable();
            $table->unsignedTinyInteger('socioeconomic_stratum')->nullable();
            $table->string('sisben_group', 5)->nullable();
            $table->string('ethnic_group', 40)->nullable();
            $table->boolean('is_conflict_victim')->default(false);
            $table->string('lives_with', 150)->nullable();
            $table->timestamps();
        });

        // Observador del estudiante.
        Schema::create('student_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_period_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->date('observed_on');
            $table->text('description');
            $table->text('actions_taken')->nullable();
            $table->boolean('is_confidential')->default(false);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'observed_on']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE student_guardian ADD CONSTRAINT sg_relationship_check CHECK (relationship IN ('madre','padre','abuelo','abuela','tio','tia','hermano','hermana','padrastro','madrastra','tutor_legal','otro'))");
            DB::statement('ALTER TABLE student_profiles ADD CONSTRAINT sp_stratum_check CHECK (socioeconomic_stratum IS NULL OR socioeconomic_stratum BETWEEN 1 AND 6)');
            DB::statement("ALTER TABLE student_observations ADD CONSTRAINT so_type_check CHECK (type IN ('academica','convivencia','positiva','general'))");
            DB::statement("ALTER TABLE students ADD CONSTRAINT students_status_check CHECK (status IN ('active','withdrawn','graduated','inactive'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE students DROP CONSTRAINT students_status_check');
        }
        Schema::dropIfExists('student_observations');
        Schema::dropIfExists('student_profiles');
        Schema::dropIfExists('student_guardian');
        Schema::dropIfExists('guardians');
        Schema::table('enrollments', fn (Blueprint $t) => $t->dropColumn('withdrawal_reason'));
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn('previous_school'));
    }
};
