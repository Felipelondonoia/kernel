<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Recursos: biblioteca de materiales y banco de preguntas compartidos entre docentes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->restrictOnDelete();
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('knowledge_area_id')->nullable()->constrained()->nullOnDelete(); // copia del área de la asignatura, para la visibilidad «área»
            $t->foreignId('academic_level_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title', 150);
            $t->text('description')->nullable();
            $t->string('kind', 10); // file | link
            $t->string('file_path')->nullable();
            $t->string('file_name', 190)->nullable();
            $t->string('mime', 120)->nullable();
            $t->unsignedInteger('size')->nullable();
            $t->string('url', 500)->nullable();
            $t->json('tags')->nullable(); // temas
            $t->string('competence', 200)->nullable();
            $t->string('dba', 300)->nullable();
            $t->string('visibility', 12)->default('institution'); // private | area | institution
            $t->unsignedInteger('uses')->default(0);
            $t->decimal('rating_avg', 3, 2)->default(0);
            $t->unsignedInteger('rating_count')->default(0);
            $t->timestamp('featured_at')->nullable();
            $t->foreignId('featured_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('removed_at')->nullable();
            $t->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('removed_reason', 300)->nullable();
            $t->timestamps();
            $t->index(['institution_id', 'removed_at', 'visibility']);
            $t->index(['subject_id', 'academic_level_id']);
        });

        Schema::create('resource_ratings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('resource_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('stars');
            $t->string('comment', 500)->nullable();
            $t->timestamps();
            $t->unique(['resource_id', 'user_id']);
        });

        // Recursos publicados por el docente para los estudiantes de una de sus asignaturas.
        Schema::create('resource_shares', function (Blueprint $t) {
            $t->id();
            $t->foreignId('resource_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subject_offering_id')->constrained()->cascadeOnDelete();
            $t->string('note', 300)->nullable();
            $t->foreignId('shared_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['resource_id', 'subject_offering_id']);
        });

        Schema::create('lesson_plan_unit_resource', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lesson_plan_unit_id')->constrained()->cascadeOnDelete();
            $t->foreignId('resource_id')->constrained()->cascadeOnDelete();
            $t->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['lesson_plan_unit_id', 'resource_id'], 'unit_resource_unique');
        });

        Schema::create('bank_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->restrictOnDelete();
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('knowledge_area_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('academic_level_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 20); // single | true_false | short (los mismos de las pruebas de Evaluar)
            $t->text('prompt');
            $t->json('options')->nullable();
            $t->json('accepted_answers')->nullable();
            $t->decimal('points', 5, 2)->default(1);
            $t->string('topic', 120)->nullable();
            $t->string('difficulty', 10)->default('medium'); // easy | medium | hard
            $t->string('visibility', 12)->default('institution');
            $t->string('fingerprint', 64); // evita guardar dos veces la misma pregunta del mismo docente
            $t->unsignedInteger('uses')->default(0);
            $t->timestamp('removed_at')->nullable();
            $t->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('removed_reason', 300)->nullable();
            $t->timestamps();
            $t->unique(['owner_id', 'fingerprint']);
            $t->index(['institution_id', 'removed_at', 'visibility']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_questions');
        Schema::dropIfExists('lesson_plan_unit_resource');
        Schema::dropIfExists('resource_shares');
        Schema::dropIfExists('resource_ratings');
        Schema::dropIfExists('resources');
    }
};
