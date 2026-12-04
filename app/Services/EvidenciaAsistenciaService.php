<?php

namespace App\Services;

use App\Enum\EstadoAsistenciaEnum;
use App\Models\Asistencia;
use Carbon\Carbon;

/**
 * Centraliza el plazo y las reglas de vigencia de las evidencias de asistencia.
 *
 * La evidencia debe quedar aprobada antes de las 15:00 (America/Lima) del
 * mismo día de la asistencia. Pasado ese momento, una asistencia PENDIENTE o
 * TARDANZA sin evidencia aprobada cambia automáticamente a FALTA.
 */
class EvidenciaAsistenciaService
{
    public const ZONA_HORARIA = 'America/Lima';

    public const HORA_LIMITE = 15;

    public function fechaLimite(Asistencia|string $asistencia): Carbon
    {
        $fecha = $asistencia instanceof Asistencia ? $asistencia->fecha : $asistencia;

        return Carbon::parse($fecha, self::ZONA_HORARIA)
            ->startOfDay()
            ->setTime(self::HORA_LIMITE, 0, 0);
    }

    public function ahora(?Carbon $ahora = null): Carbon
    {
        return ($ahora ?? Carbon::now(self::ZONA_HORARIA))
            ->copy()
            ->setTimezone(self::ZONA_HORARIA);
    }

    /**
     * El plazo vence cuando ya se alcanzó la hora límite del día de la asistencia.
     */
    public function plazoVencido(Asistencia|string $asistencia, ?Carbon $ahora = null): bool
    {
        return $this->ahora($ahora)->greaterThanOrEqualTo($this->fechaLimite($asistencia));
    }

    public function dentroDelPlazo(Asistencia|string $asistencia, ?Carbon $ahora = null): bool
    {
        return ! $this->plazoVencido($asistencia, $ahora);
    }

    public function tieneEvidenciaAprobada(Asistencia $asistencia): bool
    {
        return $asistencia->justificaciones()
            ->where('tipo', 'evidencia')
            ->where('estado', 'aprobada')
            ->exists();
    }

    public function tieneEvidenciaVigente(Asistencia $asistencia): bool
    {
        return $asistencia->justificaciones()
            ->where('tipo', 'evidencia')
            ->whereIn('estado', ['pendiente', 'aprobada'])
            ->exists();
    }

    /**
     * Una evidencia puede presentarse mientras el plazo siga vigente y no
     * exista otra pendiente o aprobada. Una evidencia rechazada no bloquea.
     */
    public function puedePresentarEvidencia(Asistencia $asistencia, ?Carbon $ahora = null): bool
    {
        $tipoPermitido = in_array($asistencia->tipo, [
            EstadoAsistenciaEnum::PENDIENTE,
            EstadoAsistenciaEnum::TARDANZA,
            EstadoAsistenciaEnum::ASISTIO,
        ], true);

        return $tipoPermitido
            && $this->dentroDelPlazo($asistencia, $ahora)
            && ! $this->tieneEvidenciaVigente($asistencia);
    }
}
