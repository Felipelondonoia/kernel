<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('piars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $table->text('diagnosis'); // cifrado
            $table->string('diagnosis_source', 500)->nullable(); // cifrado: entidad o profesional que emite el diagnóstico
            $table->date('diagnosis_date')->nullable();
            $table->boolean('has_medical_support')->default(false);
            $table->json('categories');
            $table->json('accommodations');
            $table->longText('content'); // cifrado: los anexos generados
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('status', 20)->default('in_review'); // in_review | approved | returned
            $table->string('review_comment', 1000)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('family_ack_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('family_ack_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at')->useCurrent();
            $table->timestamps();

            $table->unique(['student_id', 'academic_period_id']);
            $table->index(['institution_id', 'academic_period_id', 'status']);
        });

        Schema::create('piar_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('piar_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->string('comment', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('piar_events');
        Schema::dropIfExists('piars');
    }
};
