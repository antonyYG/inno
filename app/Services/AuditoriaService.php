<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

class AuditoriaService
{
    public function registrar(
        Model $modelo,
        string $accion,
        string $descripcion,
        array $datosAnteriores = [],
        array $datosNuevos = [],
        ?Model $causer = null
    ): void {
        $registro = activity('auditoria')
            ->performedOn($modelo)
            ->event($accion)
            ->withProperties([
                'datos_anteriores' => $datosAnteriores,
                'datos_nuevos' => $datosNuevos,
            ]);

        if ($causer) {
            $registro->by($causer);
        }

        $registro->log($descripcion);
    }
}
