<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Comunicar: mensajes familia–institución, circulares con confirmación de lectura,
 * agenda de eventos, avisos dentro de la plataforma y horario de atención.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Conversación uno a uno entre un funcionario y un acudiente, siempre sobre un estudiante.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('family_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('staff_last_read_at')->nullable();
            $table->timestamp('family_last_read_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'staff_user_id', 'family_user_id'], 'conversations_unique');
            $table->index(['staff_user_id', 'last_message_at']);
            $table->index(['family_user_id', 'last_message_at']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->text('body'); // cifrado
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });

        Schema::create('communication_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('office_hours')->nullable();
            $table->string('away_message', 300)->nullable();
            $table->timestamps();
        });

        // Circulares: los destinatarios se fijan al publicar para medir la lectura.
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->text('body');
            $table->json('audience');
            $table->boolean('requires_ack')->default(false);
            $table->string('status', 20)->default('published');
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamp('published_at')->useCurrent();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('withdraw_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'published_at']);
        });

        Schema::create('announcement_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('recipient_type', 20);
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();

            $table->unique(['announcement_id', 'user_id']);
            $table->index(['user_id', 'read_at']);
        });

        Schema::create('school_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('type', 30);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->boolean('all_day')->default(false);
            $table->string('location', 150)->nullable();
            $table->json('audience');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'starts_at']);
        });

        // Avisos dentro de la plataforma. dedupe_key agrupa avisos del mismo hecho (p. ej. las ausencias de un día).
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dedupe_key', 120)->nullable();
            $table->string('title', 200);
            $table->string('body', 500)->nullable();
            $table->string('url', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'dedupe_key']);
            $table->index(['user_id', 'read_at', 'updated_at']);
        });
    }

    public function down(): void
    {
        foreach (['user_notifications', 'school_events', 'announcement_recipients', 'announcements', 'communication_settings', 'messages', 'conversations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
