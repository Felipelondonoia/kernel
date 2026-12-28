<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Observaciones del director de grupo para el boletín de cada corte.
        Schema::create('report_card_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_period_id')->constrained()->cascadeOnDelete();
            $table->text('comment');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['enrollment_id', 'assessment_period_id'], 'report_card_comments_unique');
        });

        // Registro de documentos emitidos. El contenido se congela en `snapshot` (cifrado) y el PDF se genera desde él.
        Schema::create('issued_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('number', 30)->unique();
            $table->string('verification_code', 20)->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('academic_period_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assessment_period_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->longText('snapshot');
            $table->char('content_hash', 64);
            $table->uuid('batch_id')->nullable()->index();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 500)->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('issued_documents')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'type', 'issued_at']);
            $table->index(['student_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_documents');
        Schema::dropIfExists('report_card_comments');
    }
};
