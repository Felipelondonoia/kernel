<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Recursos físicos: inventario de equipos (video beam, portátiles…) y reservas de salas y equipos con entrega y devolución. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->restrictOnDelete();
            $t->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $t->string('code', 30); // placa de inventario
            $t->string('name', 120);
            $t->string('category', 20); // video_beam | laptop | tablet | speaker | camera | kit | other
            $t->string('serial', 80)->nullable();
            $t->string('description', 300)->nullable();
            $t->string('status', 20)->default('available'); // available | maintenance | retired
            $t->string('status_note', 300)->nullable();
            $t->timestamps();
            $t->unique(['institution_id', 'code']);
            $t->index(['institution_id', 'status']);
        });

        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->restrictOnDelete();
            $t->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('classroom_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('subject_offering_id')->nullable()->constrained()->nullOnDelete();
            $t->date('date');
            $t->time('start_time');
            $t->time('end_time');
            $t->string('purpose', 300)->nullable();
            $t->string('status', 20)->default('reserved'); // reserved | delivered | returned | cancelled
            $t->timestamp('delivered_at')->nullable();
            $t->foreignId('delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('returned_at')->nullable();
            $t->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('return_condition', 20)->nullable(); // ok | issue
            $t->string('return_notes', 500)->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('cancel_reason', 300)->nullable();
            $t->timestamps();
            $t->index(['institution_id', 'date', 'status']);
            $t->index(['classroom_id', 'date']);
        });

        Schema::create('booking_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $t->foreignId('loan_item_id')->constrained()->restrictOnDelete();
            $t->unique(['booking_id', 'loan_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_items');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('loan_items');
    }
};
