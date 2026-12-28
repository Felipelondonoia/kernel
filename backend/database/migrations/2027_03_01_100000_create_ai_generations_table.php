<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registro de cada generación. No guarda el texto enviado ni el devuelto (Ley 1581):
        // solo quién, para qué, con qué plantilla y modelo, cuánto consumió y qué decidió la persona.
        Schema::create('ai_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('feature', 40);
            $table->string('template_version', 60);
            $table->string('model', 60)->nullable();
            $table->string('status', 20); // completed | failed
            $table->string('error_code', 40)->nullable();
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 10, 6)->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->unsignedSmallInteger('anonymized_count')->default(0);
            $table->string('decision', 20)->default('pending'); // pending | accepted | discarded
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'created_at']);
            $table->index(['institution_id', 'feature']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_generations');
    }
};
