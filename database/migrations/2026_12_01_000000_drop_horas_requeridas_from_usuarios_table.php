<?php

use App\Services\PracticaService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La meta de horas es una constante del sistema (PracticaService::HORAS_REQUERIDAS).
     * En el esquema real la columna se llama horas_requeridas; se comprueba
     * también horas_necesarias para cubrir despliegues que usaron ese nombre.
     */
    public function up(): void
    {
        foreach (['horas_requeridas', 'horas_necesarias'] as $columna) {
            if (! Schema::hasColumn('usuarios', $columna)) {
                continue;
            }

            Schema::table('usuarios', function (Blueprint $table) use ($columna): void {
                $table->dropColumn($columna);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('usuarios', 'horas_requeridas')) {
            return;
        }

        Schema::table('usuarios', function (Blueprint $table): void {
            $table->unsignedInteger('horas_requeridas')
                ->default(PracticaService::HORAS_REQUERIDAS)
                ->after('fecha_fin');
        });
    }
};
