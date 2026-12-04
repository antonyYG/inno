<?php

namespace App\Console\Commands;

use App\Enum\EstadoAsistenciaEnum;
use App\Models\Asistencia;
use App\Notifications\EvidenciaAsistenciaNotification;
use App\Services\AuditoriaService;
use App\Services\EvidenciaAsistenciaService;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Signature('asistencia:procesar-evidencias {--fecha= : Fecha a procesar (Y-m-d, por defecto hoy)}')]
#[Description('Convierte en falta las asistencias pendientes o tardanzas sin evidencia aprobada antes de las 15:00. Idempotente.')]
class ProcesarEvidenciasVencidasCommand extends Command
{
    public function handle(
        EvidenciaAsistenciaService $evidenciaService,
        AuditoriaService $auditoriaService
    ): int {
        try {
            $ahora = Carbon::now(EvidenciaAsistenciaService::ZONA_HORARIA);

            $fecha = $this->option('fecha')
                ? Carbon::parse((string) $this->option('fecha'), EvidenciaAsistenciaService::ZONA_HORARIA)->startOfDay()
                : $ahora->copy()->startOfDay();

            if ($fecha->gt($ahora->copy()->startOfDay())) {
                $this->error('No se puede procesar una fecha futura.');

                return self::FAILURE;
            }

            if (! $fecha->isWeekday()) {
                $this->info("La fecha {$fecha->toDateString()} es fin de semana: no se procesan evidencias.");

                return self::SUCCESS;
            }

            if (
                $fecha->isSameDay($ahora)
                && $ahora->lt($evidenciaService->fechaLimite($fecha->toDateString()))
            ) {
                $this->info('Aún no son las 15:00 del día actual: no se procesan evidencias.');

                return self::SUCCESS;
            }

            $cambios = $this->procesar($fecha, $evidenciaService, $auditoriaService);

            $this->info("Procesamiento de evidencias {$fecha->toDateString()} finalizado.");
            $this->line('Asistencias convertidas en falta: '.count($cambios));

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);

            $this->error('El procesamiento de evidencias falló: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * @return array<int, Asistencia>
     */
    private function procesar(
        Carbon $fecha,
        EvidenciaAsistenciaService $evidenciaService,
        AuditoriaService $auditoriaService
    ): array {
        $asistencias = Asistencia::query()
            ->whereDate('fecha', $fecha->toDateString())
            ->whereIn('tipo', [
                EstadoAsistenciaEnum::PENDIENTE->value,
                EstadoAsistenciaEnum::TARDANZA->value,
            ])
            ->get();

        $cambios = [];

        foreach ($asistencias as $asistencia) {
            $cambio = DB::transaction(function () use (
                $asistencia,
                $evidenciaService,
                $auditoriaService
            ): ?Asistencia {
                $bloqueada = Asistencia::query()
                    ->whereKey($asistencia->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($bloqueada === null) {
                    return null;
                }

                // La aprobación de una evidencia pudo ocurrir antes de obtener el bloqueo.
                if (! in_array($bloqueada->tipo, [
                    EstadoAsistenciaEnum::PENDIENTE,
                    EstadoAsistenciaEnum::TARDANZA,
                ], true)) {
                    return null;
                }

                if ($evidenciaService->tieneEvidenciaAprobada($bloqueada)) {
                    return null;
                }

                $estadoAnterior = $bloqueada->tipo->value;
                $fechaLimite = $evidenciaService->fechaLimite($bloqueada);

                $bloqueada->tipo = EstadoAsistenciaEnum::FALTO;
                $bloqueada->save();

                $auditoriaService->registrar(
                    $bloqueada,
                    'falta_por_vencimiento_evidencia',
                    'La asistencia cambió a falta porque no se aprobó una evidencia antes de las 15:00.',
                    [
                        'estado' => $estadoAnterior,
                        'tipo' => $estadoAnterior,
                    ],
                    [
                        'estado' => EstadoAsistenciaEnum::FALTO->value,
                        'tipo' => EstadoAsistenciaEnum::FALTO->value,
                        'motivo' => 'vencimiento_evidencia',
                        'fecha_limite' => $fechaLimite->toDateTimeString(),
                        'fecha_proceso' => Carbon::now(EvidenciaAsistenciaService::ZONA_HORARIA)->toDateTimeString(),
                        'responsable' => 'automático',
                    ]
                );

                $bloqueada->loadMissing('usuario');

                if ($bloqueada->usuario !== null) {
                    $bloqueada->usuario->notify(
                        new EvidenciaAsistenciaNotification(
                            $bloqueada,
                            EvidenciaAsistenciaNotification::MOTIVO_VENCIMIENTO
                        )
                    );
                }

                return $bloqueada;
            });

            if ($cambio !== null) {
                $cambios[] = $cambio;
            }
        }

        return $cambios;
    }
}
