<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Metadatos de Kernel Aula sobre las tablas de Spatie Permission:
 * - roles: nombre visible, descripción, rol de sistema (no editable por no-superadmin) y estado.
 * - permissions: módulo y acción para construir la matriz de permisos en la interfaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('display_name', 100)->after('name');
            $table->string('description', 255)->nullable()->after('guard_name');
            $table->boolean('is_system')->default(false)->after('description');
            $table->boolean('is_active')->default(true)->after('is_system');
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->string('module', 50)->after('name');
            $table->string('action', 30)->after('module');
            $table->string('description', 255)->nullable()->after('guard_name');

            $table->index('module');
        });
    }

    public function down(): void
    {
        Schema::table('permissions', function (Blueprint $table) {
            $table->dropIndex(['module']);
            $table->dropColumn(['module', 'action', 'description']);
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['display_name', 'description', 'is_system', 'is_active']);
        });
    }
};
