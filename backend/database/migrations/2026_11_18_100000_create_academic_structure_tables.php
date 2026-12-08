<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Estructura académica base: jornadas, años y periodos, programas y niveles, áreas y asignaturas.
 * En colegios, el periodo académico suele ser el año lectivo (tipo annual) y los bimestres se
 * modelan como cortes evaluativos (Fase 5). En educación superior, el periodo es el semestre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 80);
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['institution_id', 'code']);
        });

        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('name', 50);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 30)->default('planning');
            $table->timestamps();

            $table->unique(['institution_id', 'name']);
        });

        Schema::create('academic_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->string('period_type', 30)->default('annual');
            $table->unsignedTinyInteger('sequence')->default(1);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 30)->default('planning');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['academic_year_id', 'sequence']);
            $table->index(['institution_id', 'status']);
        });

        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('program_type', 30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['institution_id', 'code']);
        });

        Schema::create('academic_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 80);
            $table->unsignedTinyInteger('sequence');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['program_id', 'sequence']);
            $table->unique(['program_id', 'code']);
        });

        Schema::create('knowledge_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['institution_id', 'code']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('knowledge_area_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->decimal('default_weekly_hours', 4, 1);
            $table->unsignedTinyInteger('default_credits')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['institution_id', 'code']);
            $table->index(['institution_id', 'is_active']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_time_check CHECK (start_time IS NULL OR end_time IS NULL OR end_time > start_time)');
            DB::statement('ALTER TABLE academic_years ADD CONSTRAINT academic_years_dates_check CHECK (ends_on > starts_on)');
            DB::statement('ALTER TABLE academic_periods ADD CONSTRAINT academic_periods_dates_check CHECK (ends_on > starts_on)');
            DB::statement('ALTER TABLE subjects ADD CONSTRAINT subjects_hours_check CHECK (default_weekly_hours > 0 AND default_weekly_hours <= 40)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('knowledge_areas');
        Schema::dropIfExists('academic_levels');
        Schema::dropIfExists('programs');
        Schema::dropIfExists('academic_periods');
        Schema::dropIfExists('academic_years');
        Schema::dropIfExists('shifts');
    }
};
