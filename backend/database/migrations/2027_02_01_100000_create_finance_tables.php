<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Finanzas y cartera. Valores en pesos colombianos enteros (sin decimales). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_concepts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $t->string('code', 30);
            $t->string('name', 120);
            $t->string('kind', 20); // enrollment, tuition, service, other
            $t->boolean('is_optional')->default(false); // solo a quien lo tome (transporte, alimentación)
            $t->boolean('late_fee')->default(true); // genera recargo por mora
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['institution_id', 'code']);
        });

        Schema::create('fee_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $t->foreignId('academic_period_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fee_concept_id')->constrained()->cascadeOnDelete();
            $t->foreignId('academic_level_id')->nullable()->constrained()->nullOnDelete(); // null = todos los grados
            $t->unsignedBigInteger('amount');
            $t->unsignedTinyInteger('installments')->default(1);
            $t->date('first_due_on');
            $t->timestamps();
            $t->unique(['academic_period_id', 'fee_concept_id', 'academic_level_id'], 'fee_schedules_unique');
        });

        Schema::create('fee_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('academic_period_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fee_concept_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['student_id', 'academic_period_id', 'fee_concept_id'], 'fee_subscriptions_unique');
        });

        Schema::create('student_benefits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('academic_period_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fee_concept_id')->nullable()->constrained()->nullOnDelete(); // null = todos los conceptos
            $t->string('kind', 10); // percent, fixed
            $t->unsignedBigInteger('value');
            $t->string('reason', 150);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('charges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $t->foreignId('academic_period_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fee_concept_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('fee_schedule_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('installment')->nullable();
            $t->foreignId('payment_plan_id')->nullable();
            $t->string('description', 150);
            $t->unsignedBigInteger('amount');
            $t->unsignedBigInteger('discount')->default(0);
            $t->unsignedBigInteger('late_fee')->default(0);
            $t->unsignedBigInteger('paid')->default(0);
            $t->date('due_on');
            $t->string('status', 15)->default('pending'); // pending, partial, paid, agreement, void
            $t->string('void_reason', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['student_id', 'fee_schedule_id', 'installment'], 'charges_schedule_unique');
            $t->index(['institution_id', 'status', 'due_on']);
        });

        Schema::create('payment_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('total');
            $t->unsignedTinyInteger('installments');
            $t->string('status', 15)->default('active'); // active, completed, cancelled
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('bank_statements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $t->string('file_name', 200);
            $t->unsignedInteger('lines')->default(0);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('number', 20);
            $t->date('paid_on');
            $t->unsignedBigInteger('amount');
            $t->string('method', 15); // cash, transfer, deposit, card, other
            $t->string('bank_reference', 80)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 10)->default('valid'); // valid, void
            $t->string('void_reason', 200)->nullable();
            $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('voided_at')->nullable();
            $t->timestamps();
            $t->unique(['institution_id', 'number']);
        });

        Schema::create('bank_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bank_statement_id')->constrained()->cascadeOnDelete();
            $t->date('posted_on');
            $t->string('description', 200)->nullable();
            $t->string('reference', 80)->nullable();
            $t->unsignedBigInteger('amount');
            $t->string('status', 12)->default('unmatched'); // unmatched, matched, ignored
            $t->foreignId('suggested_student_id')->nullable()->constrained('students')->nullOnDelete();
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('charge_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('amount');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['payment_allocations', 'bank_lines', 'payments', 'bank_statements', 'payment_plans', 'charges', 'student_benefits', 'fee_subscriptions', 'fee_schedules', 'fee_concepts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
