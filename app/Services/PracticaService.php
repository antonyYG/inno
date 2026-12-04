<?php

namespace App\Services;

use App\Enum\EstadoAsistenciaEnum;
use App\Enum\EstadoPeriodoPracticaEnum;
use App\Models\Asistencia;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas centralizadas de horas, inasistencias y periodo de prácticas.
 */
class PracticaService
{
    /** Meta de horas de prácticas para todo el sistema. */
    public const HORAS_REQUERIDAS = 360;

    private const ZONA_HORARIA = 'America/Lima';

    public function __construct(
        protected AuditoriaService $auditoriaService
    ) {}

    public function segundosRequeridos(): int
    {
        return self::HORAS_REQUERIDAS * 3600;
    }

    /**
     * Asistencias del practicante con sus justificaciones cargadas.
     *
     * @return Collection<int, Asistencia>
     */
    public function asistencias(User $usuario): Collection
    {
        return $usuario->asistencias()
            ->with('justificaciones:id,asistencia_id,tipo,estado')
            ->get(['id', 'usuario_id', 'fecha', 'tipo', 'tiempo_trabajado']);
    }

    /**
     * Devuelve las asistencias válidas, sin duplicar registros ni redondear.
     *
     * @param  Collection<int, Asistencia>  $asistencias
     * @return Collection<int, Asistencia>
     */
    public function asistenciasValidas(Collection $asistencias): Collection
    {
        return $asistencias
            ->whereIn('tipo', [
                EstadoAsistenciaEnum::ASISTIO,
                EstadoAsistenciaEnum::TARDANZA,
            ])
            ->filter(fn (Asistencia $asistencia) => filled($asistencia->tiempo_trabajado))
            ->unique('id')
            ->values();
    }

    public function segundosAcumulados(Collection $asistencias): int
    {
        return $this->asistenciasValidas($asistencias)
            ->reduce(
                fn (int $total, Asistencia $asistencia) => $total + $this->aSegundos((string) $asistencia->tiempo_trabajado),
                0
            );
    }

    public function horasCompletadas(User $usuario, ?int $segundosAcumulados = null): bool
    {
        $segundos = $segundosAcumulados ?? $this->segundosAcumulados($this->asistencias($usuario));

        return $segundos >= $this->segundosRequeridos();
    }

    /**
     * Estado único del periodo: fechas, horas y decisión administrativa.
     */
    public function estado(
        User $usuario,
        ?int $segundosAcumulados = null,
        ?Carbon $hoy = null
    ): EstadoPeriodoPracticaEnum {
        // Un administrador nunca queda sujeto al periodo de prácticas.
        if ($usuario->hasRole('admin')) {
            return EstadoPeriodoPracticaEnum::EN_PERIODO;
        }

        if (! $usuario->estado) {
            return EstadoPeriodoPracticaEnum::FUERA_DE_PERIODO;
        }

        $segundos = $segundosAcumulados ?? $this->segundosAcumulados($this->asistencias($usuario));

        if ($segundos >= $this->segundosRequeridos()) {
            return EstadoPeriodoPracticaEnum::HORAS_COMPLETADAS;
        }

        $hoy = ($hoy ?? Carbon::today(self::ZONA_HORARIA))->copy()->startOfDay();

        if ($usuario->fecha_inicio && $hoy->lt($usuario->fecha_inicio->copy()->startOfDay())) {
            return EstadoPeriodoPracticaEnum::FUERA_DE_PERIODO;
        }

        if ($usuario->fecha_fin && $hoy->gt($usuario->fecha_fin->copy()->startOfDay())) {
            return EstadoPeriodoPracticaEnum::PENDIENTE_REVISION;
        }

        return EstadoPeriodoPracticaEnum::EN_PERIODO;
    }

    public function puedeAcceder(User $usuario, ?Carbon $hoy = null): bool
    {
        return $this->estado($usuario, null, $hoy) !== EstadoPeriodoPracticaEnum::FUERA_DE_PERIODO;
    }

    public function necesitaAmpliacion(User $usuario, ?Carbon $hoy = null): bool
    {
        return $this->estado($usuario, null, $hoy) === EstadoPeriodoPracticaEnum::PENDIENTE_REVISION;
    }

    /**
     * Faltas y justificaciones aprobadas contadas por fecha única.
     *
     * @param  Collection<int, Asistencia>|null  $asistencias
     * @return array<string, mixed>
     */
    public function inasistencias(
        User $usuario,
        ?Carbon $hoy = null,
        ?Collection $asistencias = null
    ): array {
        $hoy = ($hoy ?? Carbon::today(self::ZONA_HORARIA))->copy()->startOfDay();

        $inicio = $usuario->fecha_inicio?->copy()->startOfDay();
        $fin = $usuario->fecha_fin?->copy()->startOfDay();

        $faltas = collect();
        $justificadas = collect();
        $pendientes = collect();

        foreach ($asistencias ?? $this->asistencias($usuario) as $asistencia) {
            $fecha = Carbon::parse($asistencia->fecha)->startOfDay();

            if ($inicio && $fecha->lt($inicio)) {
                continue;
            }

            if ($fin && $fecha->gt($fin)) {
                continue;
            }

            if ($fecha->gt($hoy)) {
                continue;
            }

            $clave = $fecha->toDateString();

            $justificacionAprobada = $asistencia->justificaciones->contains(
                fn ($justificacion) => $justificacion->tipo === 'justificacion'
                    && $justificacion->estado === 'aprobada'
            );

            if ($justificacionAprobada || $asistencia->tipo === EstadoAsistenciaEnum::JUSTIFICADO) {
                $justificadas->put($clave, true);

                continue;
            }

            if ($asistencia->tipo === EstadoAsistenciaEnum::FALTO) {
                $faltas->put($clave, true);

                continue;
            }

            if ($asistencia->tipo === EstadoAsistenciaEnum::PENDIENTE) {
                $pendientes->put($clave, true);
            }
        }

        return [
            'dias_faltas' => $faltas->count(),
            'dias_justificados' => $justificadas->count(),
            'dias_pendientes_revision' => $pendientes->count(),
            'dias_ampliacion_recomendados' => $faltas->count(),
            'fechas_faltas' => $faltas->keys()->sort()->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, Asistencia>|null  $asistencias
     * @return array<string, mixed>
     */
    public function resumen(User $usuario, ?Carbon $hoy = null, ?Collection $asistencias = null): array
    {
        $hoy = ($hoy ?? Carbon::today(self::ZONA_HORARIA))->copy()->startOfDay();
        $asistencias = $asistencias ?? $this->asistencias($usuario);

        $segundos = $this->segundosAcumulados($asistencias);
        $requeridos = $this->segundosRequeridos();
        $restantes = max(0, $requeridos - $segundos);
        $estado = $this->estado($usuario, $segundos, $hoy);

        return [
            'id' => $usuario->id,
            'nombre' => $usuario->nombre,
            'apellidos' => $usuario->apellidos,
            'email' => $usuario->email,

            'fecha_inicio' => $usuario->fecha_inicio?->format('d/m/Y'),
            'fecha_fin' => $usuario->fecha_fin?->format('d/m/Y'),
            'fecha_inicio_original' => $usuario->fecha_inicio?->toDateString(),
            'fecha_fin_original' => $usuario->fecha_fin?->toDateString(),

            'horas_requeridas' => self::HORAS_REQUERIDAS,
            'segundos_acumulados' => $segundos,
            'segundos_restantes' => $restantes,
            'horas_acumuladas' => $this->formatearTiempo($segundos),
            'horas_restantes' => $this->formatearTiempo($restantes),
            'porcentaje' => min(100, round(($segundos / $requeridos) * 100, 2)),

            'estado_periodo' => $estado->value,
            'estado_periodo_label' => $estado->label(),
            'horas_completadas' => $estado === EstadoPeriodoPracticaEnum::HORAS_COMPLETADAS,
            'necesita_ampliacion' => $estado === EstadoPeriodoPracticaEnum::PENDIENTE_REVISION,

            ...$this->inasistencias($usuario, $hoy, $asistencias),
        ];
    }

    /**
     * Resumen de varios practicantes con una sola consulta de asistencias.
     *
     * @param  Collection<int, User>  $usuarios
     * @return Collection<int, array<string, mixed>>
     */
    public function resumenMasivo(Collection $usuarios, ?Carbon $hoy = null): Collection
    {
        $hoy = ($hoy ?? Carbon::today(self::ZONA_HORARIA))->copy()->startOfDay();

        $asistencias = Asistencia::with('justificaciones:id,asistencia_id,tipo,estado')
            ->whereIn('usuario_id', $usuarios->pluck('id')->all())
            ->get(['id', 'usuario_id', 'fecha', 'tipo', 'tiempo_trabajado'])
            ->groupBy('usuario_id');

        return $usuarios->map(
            fn (User $usuario) => $this->resumen(
                $usuario,
                $hoy,
                $asistencias->get($usuario->id, new Collection)
            )
        );
    }

    /**
     * Amplía la fecha de fin y deja constancia en el activity_log existente.
     */
    public function ampliarFechaFin(User $usuario, Carbon $nuevaFecha, string $motivo): User
    {
        $administrador = auth()->user();

        if (! $administrador instanceof User || ! $administrador->hasRole('admin')) {
            throw new AuthorizationException('Solo un administrador puede ampliar el periodo de prácticas.');
        }

        $nuevaFecha = $nuevaFecha->copy()->startOfDay();
        $fechaFinActual = $usuario->fecha_fin?->copy()->startOfDay();

        if (! $fechaFinActual) {
            throw ValidationException::withMessages([
                'fecha_fin' => 'El practicante no tiene una fecha de fin configurada.',
            ]);
        }

        if (! $nuevaFecha->gt($fechaFinActual)) {
            throw ValidationException::withMessages([
                'fecha_fin' => 'La nueva fecha debe ser posterior a la fecha de fin actual.',
            ]);
        }

        if ($usuario->fecha_inicio && $nuevaFecha->lt($usuario->fecha_inicio->copy()->startOfDay())) {
            throw ValidationException::withMessages([
                'fecha_fin' => 'La nueva fecha no puede ser anterior a la fecha de inicio.',
            ]);
        }

        return DB::transaction(function () use ($usuario, $administrador, $nuevaFecha, $motivo, $fechaFinActual): User {
            $actualizado = User::whereKey($usuario->id)->lockForUpdate()->firstOrFail();

            $hoy = Carbon::today(self::ZONA_HORARIA)->copy()->startOfDay();
            $segundos = $this->segundosAcumulados($this->asistencias($actualizado));
            $estadoAnterior = $this->estado($actualizado, $segundos, $hoy)->value;

            $actualizado->fecha_fin = $nuevaFecha;
            $actualizado->save();

            $actualizado->refresh();
            $estadoNuevo = $this->estado($actualizado, $segundos, $hoy)->value;

            $this->auditoriaService->registrar(
                $actualizado,
                'periodo_ampliado',
                sprintf(
                    'Se amplió la fecha de fin de %s de %s a %s. Motivo: %s',
                    $actualizado->nombre.' '.$actualizado->apellidos,
                    $fechaFinActual->toDateString(),
                    $nuevaFecha->toDateString(),
                    $motivo
                ),
                [
                    'fecha_fin' => $fechaFinActual->toDateString(),
                    'estado_periodo' => $estadoAnterior,
                ],
                [
                    'fecha_fin' => $nuevaFecha->toDateString(),
                    'motivo' => $motivo,
                    'estado_periodo' => $estadoNuevo,
                    'administrador_id' => $administrador->id,
                    'administrador_nombre' => $administrador->nombre.' '.$administrador->apellidos,
                ],
                $administrador
            );

            return $actualizado;
        });
    }

    private function aSegundos(string $tiempo): int
    {
        $partes = explode(':', $tiempo);

        return ((int) ($partes[0] ?? 0) * 3600)
            + ((int) ($partes[1] ?? 0) * 60)
            + (int) ($partes[2] ?? 0);
    }

    private function formatearTiempo(int $segundos): string
    {
        return sprintf(
            '%02d:%02d',
            intdiv($segundos, 3600),
            intdiv($segundos % 3600, 60)
        );
    }
}
