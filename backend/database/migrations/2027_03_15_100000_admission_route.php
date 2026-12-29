<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ruta de admisión: invitación por correo, citas con psicología y coordinación, test de entrevista,
 * validación con compromisos y soportes de pago verificados por secretaría.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_level_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guardian_name', 120);
            $table->string('email', 150);
            $table->string('token_hash', 64)->unique();
            $table->string('mail_status', 20)->default('pending');
            $table->unsignedSmallInteger('sent_count')->default(0);
            $table->timestamp('last_sent_at')->nullable();
            $table->dateTime('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['institution_id', 'academic_period_id']);
        });

        Schema::table('applicants', function (Blueprint $table) {
            $table->foreignId('invitation_id')->nullable()->after('token_hash')->constrained('admission_invitations')->nullOnDelete();
            $table->text('interview_test')->nullable();
            $table->string('interview_concept', 30)->nullable();
            $table->text('interview_recommendations')->nullable();
            $table->foreignId('interview_done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('interview_done_at')->nullable();
            $table->dateTime('coord_at')->nullable();
            $table->string('coord_place', 150)->nullable();
            $table->foreignId('coordinator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('validation_result', 30)->nullable();
            $table->text('validation_notes')->nullable();
            $table->json('commitments')->nullable();
            $table->boolean('commitments_accepted')->default(false);
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
        });

        Schema::create('applicant_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_id')->constrained()->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name', 200);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->unsignedInteger('amount');
            $table->date('paid_on');
            $table->string('reference', 80)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('comment', 300)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('finance_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->timestamps();
        });

        // La etapa «entrevista programada» pasa a ser «en proceso».
        DB::table('applicants')->where('status', 'interview')->update(['status' => 'in_process']);
    }

    public function down(): void
    {
        DB::table('applicants')->where('status', 'in_process')->update(['status' => 'interview']);
        Schema::dropIfExists('applicant_payments');
        Schema::table('applicants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invitation_id');
            $table->dropConstrainedForeignId('interview_done_by');
            $table->dropConstrainedForeignId('coordinator_id');
            $table->dropConstrainedForeignId('validated_by');
            $table->dropColumn(['interview_test', 'interview_concept', 'interview_recommendations', 'interview_done_at', 'coord_at', 'coord_place',
                'validation_result', 'validation_notes', 'commitments', 'commitments_accepted', 'validated_at']);
        });
        Schema::dropIfExists('admission_invitations');
    }
};
