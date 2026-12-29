<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agrega «Certificado de comportamiento» a los documentos que se piden al acudiente,
 * después del certificado de notas, en los colegios que ya tienen su lista configurada.
 */
return new class extends Migration
{
    public function up(): void
    {
        $institutions = DB::table('admission_requirements')->distinct()->pluck('institution_id');
        foreach ($institutions as $inst) {
            $list = DB::table('admission_requirements')->where('institution_id', $inst);
            if ((clone $list)->where('name', 'like', '%comportamiento%')->exists()) {
                continue;
            }
            $notes = (clone $list)->where('name', 'like', 'Certificado de notas%')->value('sort');
            $sort = $notes !== null ? $notes + 1 : ((clone $list)->max('sort') ?? -1) + 1;
            (clone $list)->where('sort', '>=', $sort)->increment('sort');
            DB::table('admission_requirements')->insert([
                'institution_id' => $inst, 'name' => 'Certificado de comportamiento', 'description' => 'Expedido por el colegio anterior.',
                'level_ids' => null, 'is_required' => false, 'sort' => $sort, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('admission_requirements')->where('name', 'Certificado de comportamiento')->delete();
    }
};
