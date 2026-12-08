<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Núcleo institucional e identidad de personas.
 * Se ejecuta antes que `users` porque la cuenta de acceso referencia institución y persona.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 200);
            $table->string('legal_id', 30)->nullable();
            $table->string('institution_type', 30)->default('school');
            $table->string('email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address', 200)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('logo_path')->nullable();
            $table->char('primary_color', 7)->nullable();
            $table->char('secondary_color', 7)->nullable();
            $table->string('timezone', 50)->default('America/Bogota');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('address', 200)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('phone', 30)->nullable();
            $table->boolean('is_main')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['institution_id', 'code']);
        });

        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->string('document_type', 10);
            $table->string('document_number', 30);
            $table->string('first_name', 80);
            $table->string('middle_name', 80)->nullable();
            $table->string('last_name', 80);
            $table->string('second_last_name', 80)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('sex', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('address', 200)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('emergency_contact_name', 150)->nullable();
            $table->string('emergency_contact_phone', 30)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['institution_id', 'document_type', 'document_number'], 'people_document_unique');
            $table->index(['last_name', 'first_name']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE institutions ADD CONSTRAINT institutions_type_check CHECK (institution_type IN ('school','higher_education','other'))");
            DB::statement("ALTER TABLE institutions ADD CONSTRAINT institutions_colors_check CHECK ((primary_color IS NULL OR primary_color REGEXP '^#[0-9A-Fa-f]{6}$') AND (secondary_color IS NULL OR secondary_color REGEXP '^#[0-9A-Fa-f]{6}$'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('people');
        Schema::dropIfExists('campuses');
        Schema::dropIfExists('institutions');
    }
};
