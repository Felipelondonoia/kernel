<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** El certificado de comportamiento queda opcional (en los colegios donde se agregó como obligatorio). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('admission_requirements')->where('name', 'Certificado de comportamiento')->update(['is_required' => false, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Se deja como esté: cada colegio decide en Admisiones → Configuración.
    }
};
