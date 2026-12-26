<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Convivencia escolar (Ley 1620 de 2013, Decreto 1965 de 2013): casos por tipo de situación,
 * ruta de atención con responsables y vencimientos, bitácora con descargos, citaciones,
 * compromisos y remisiones. Los textos del caso se guardan cifrados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coexistence_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_period_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 20)->unique();
            $table->unsignedTinyInteger('situation_type');
            $table->string('category', 40);
            $table->string('title', 150);
            $table->text('description');
            $table->date('occurred_on');
            $table->string('place', 150)->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('class_session_note_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('closing_summary')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['institution_id', 'status']);
        });

        Schema::create('coexistence_case_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coexistence_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('role', 30);
            $table->timestamps();

            $table->unique(['coexistence_case_id', 'student_id'], 'coex_case_student_unique');
        });

        Schema::create('coexistence_case_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coexistence_case_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->string('code', 40);
            $table->string('title', 150);
            $table->string('guidance', 500)->nullable();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'due_on']);
        });

        Schema::create('coexistence_case_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coexistence_case_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('summary', 255);
            $table->text('body')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('coexistence_citations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coexistence_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('scheduled_at');
            $table->string('place', 150);
            $table->string('reason', 500);
            $table->string('status', 20)->default('scheduled');
            $table->text('outcome')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('coexistence_commitments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coexistence_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('party', 20);
            $table->string('description', 1000);
            $table->date('due_on');
            $table->string('status', 20)->default('pending');
            $table->string('review_notes', 1000)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('coexistence_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coexistence_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('destination', 30);
            $table->text('reason');
            $table->string('status', 20)->default('sent');
            $table->text('response')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['destination', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['coexistence_referrals', 'coexistence_commitments', 'coexistence_citations', 'coexistence_case_actions',
            'coexistence_case_steps', 'coexistence_case_students', 'coexistence_cases'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
