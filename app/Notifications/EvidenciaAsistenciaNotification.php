<?php

namespace App\Notifications;

use App\Models\Asistencia;
use App\Services\EvidenciaAsistenciaService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class EvidenciaAsistenciaNotification extends Notification
{
    use Queueable;

    public const MOTIVO_RECHAZO = 'rechazada';

    public const MOTIVO_VENCIMIENTO = 'vencida';

    public function __construct(
        public Asistencia $asistencia,
        public string $motivo,
        public ?string $observacion = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $fecha = Carbon::parse(
            $this->asistencia->fecha,
            EvidenciaAsistenciaService::ZONA_HORARIA
        );

        $esRechazo = $this->motivo === self::MOTIVO_RECHAZO;

        return [
            'tipo' => $esRechazo ? 'evidencia' : 'falta',
            'titulo' => $esRechazo
                ? 'Evidencia rechazada'
                : 'Falta registrada automáticamente',
            'mensaje' => $esRechazo
                ? "Tu evidencia del {$fecha->translatedFormat('d/m/Y')} fue rechazada. Puedes volver a presentarla antes de las 15:00."
                : "No se aprobó una evidencia antes de las 15:00 del {$fecha->translatedFormat('d/m/Y')}. Tu asistencia quedó registrada como falta.",
            'fecha' => $fecha->toDateString(),
            'fecha_calendario' => $fecha->toDateString(),
            'asistencia_id' => $this->asistencia->id,
            'asistencia_ids' => [$this->asistencia->id],
            'estado' => $this->motivo,
            'observacion' => $this->observacion,
        ];
    }
}
