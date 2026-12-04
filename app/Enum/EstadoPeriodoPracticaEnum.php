<?php

namespace App\Enum;

enum EstadoPeriodoPracticaEnum: string
{
    case EN_PERIODO = 'en_periodo';
    case PENDIENTE_REVISION = 'pendiente_revision';
    case HORAS_COMPLETADAS = 'horas_completadas';
    case FUERA_DE_PERIODO = 'fuera_de_periodo';

    public function label(): string
    {
        return match ($this) {
            self::EN_PERIODO => 'En periodo',
            self::PENDIENTE_REVISION => 'Pendiente de revisión administrativa',
            self::HORAS_COMPLETADAS => 'Horas completadas',
            self::FUERA_DE_PERIODO => 'Fuera de periodo',
        };
    }
}
