<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Franjas (horas clase) de cada jornada: las columnas del horario general. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();

            $table->unique(['shift_id', 'sequence']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE class_periods ADD CONSTRAINT class_periods_time_check CHECK (end_time > start_time)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_periods');
    }
};
