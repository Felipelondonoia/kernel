<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Seguimiento de las alertas tempranas: qué se hizo con un estudiante en riesgo y quién lo hizo.
        Schema::create('risk_followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('assessment_period_id')->nullable()->constrained()->nullOnDelete();
            $table->string('level', 10);
            $table->json('reasons');
            $table->string('action', 30);
            $table->text('notes')->nullable();
            $table->date('due_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['student_id', 'assessment_period_id']);
            $table->index(['institution_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_followups');
    }
};
