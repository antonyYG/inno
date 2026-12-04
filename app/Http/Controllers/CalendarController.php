<?php

namespace App\Http\Controllers;

use App\Enum\EstadoAsistenciaEnum;
use App\Models\Asistencia;
use App\Notifications\EvidenciaAsistenciaNotification;
use App\Services\AuditoriaJustificacionService;
use App\Services\AuditoriaService;
use App\Services\CalendarService;
use App\Services\EvidenciaAsistenciaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class CalendarController extends Controller
{
    public function __construct(
        protected CalendarService $calendarService,
        protected AuditoriaService $auditoriaService,
        protected AuditoriaJustificacionService $auditoriaJustificacionService,
        protected EvidenciaAsistenciaService $evidenciaService
    ) {}

    public function index()
    {
        if (auth()->user()->hasRole('practicante')) {
            return view('practicing.calendar.index');
        }

        return view('admin.calendar.index');
    }

    public function data()
    {
        return $this->calendarService->getAttendances();
    }

    /**
     * Validar evidencia del practicante.
     *
     * La aprobación conserva literalmente el estado original de la asistencia
     * (PENDIENTE o TARDANZA). Solo se permite antes de las 15:00 del día.
     */
    public function validarAsistencia(Asistencia $asistencia, Request $request)
    {
        $data = $request->validate([
            'observacion' => 'nullable|string|max:1000',
        ]);

        try {
            return DB::transaction(function () use ($asistencia, $data) {
                $bloqueada = Asistencia::query()
                    ->whereKey($asistencia->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $tipoAnterior = $this->obtenerEstado($bloqueada->tipo);

                // Solo las asistencias que admiten evidencia están sujetas al
                // plazo de las 15:00. Una falta confirmada no depende de él.
                $admiteEvidencia = in_array($bloqueada->tipo, [
                    EstadoAsistenciaEnum::PENDIENTE,
                    EstadoAsistenciaEnum::TARDANZA,
                    EstadoAsistenciaEnum::ASISTIO,
                ], true);

                if ($admiteEvidencia && $this->evidenciaService->plazoVencido($bloqueada)) {
                    return response()->json([
                        'message' => 'El plazo para aprobar la evidencia venció a las 15:00. La evidencia ya no puede validarse.',
                    ], 422);
                }

                $aprobadas = 0;

                if ($admiteEvidencia) {
                    // La aprobación no modifica el estado de la asistencia.
                    $aprobadas = $this->actualizarJustificaciones(
                        $bloqueada,
                        'evidencia',
                        'aprobada',
                        $data['observacion'] ?? null
                    );
                }

                $this->auditoriaService->registrar(
                    $bloqueada,
                    'evidencia_validada',
                    $admiteEvidencia
                        ? 'El administrador validó la evidencia. El estado de la asistencia se mantiene.'
                        : 'El administrador confirmó la falta. El estado de la asistencia se mantiene.',
                    [
                        'estado' => $tipoAnterior,
                        'tipo' => $tipoAnterior,
                    ],
                    array_filter([
                        'estado' => $tipoAnterior,
                        'tipo' => $tipoAnterior,
                        'estado_evidencia' => $aprobadas > 0 ? 'aprobada' : null,
                    ], fn (mixed $valor): bool => $valor !== null)
                );

                return response()->json([
                    'message' => $admiteEvidencia
                        ? 'La evidencia ha sido validada. El estado de la asistencia se mantiene.'
                        : 'La falta ha sido confirmada.',
                ]);
            });

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Ocurrió un error al validar la asistencia.',
            ], 500);
        }
    }

    /**
     * Rechazar evidencia del practicante.
     *
     * El rechazo no cambia la asistencia a falta: solo invalida la evidencia y
     * notifica al practicante para que pueda volver a presentarla antes de las
     * 15:00. Si no lo hace, el comando automático registrará la falta.
     */
    public function rechazarAsistencia(Asistencia $asistencia, Request $request)
    {
        $data = $request->validate([
            'observacion' => 'nullable|string|max:1000',
        ]);

        try {
            return DB::transaction(function () use ($asistencia, $data) {
                $bloqueada = Asistencia::query()
                    ->whereKey($asistencia->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $tipoAnterior = $this->obtenerEstado($bloqueada->tipo);

                $rechazadas = $this->actualizarJustificaciones(
                    $bloqueada,
                    'evidencia',
                    'rechazada',
                    $data['observacion'] ?? null
                );

                $this->auditoriaService->registrar(
                    $bloqueada,
                    'evidencia_rechazada',
                    'El administrador rechazó la evidencia. La asistencia conserva su estado original.',
                    [
                        'estado' => $tipoAnterior,
                        'tipo' => $tipoAnterior,
                    ],
                    [
                        'estado' => $tipoAnterior,
                        'tipo' => $tipoAnterior,
                        'estado_evidencia' => 'rechazada',
                    ]
                );

                if ($rechazadas > 0) {
                    $bloqueada->loadMissing('usuario');

                    if ($bloqueada->usuario !== null) {
                        $bloqueada->usuario->notify(
                            new EvidenciaAsistenciaNotification(
                                $bloqueada,
                                EvidenciaAsistenciaNotification::MOTIVO_RECHAZO,
                                $data['observacion'] ?? null
                            )
                        );
                    }
                }

                return response()->json([
                    'message' => 'La evidencia ha sido rechazada. El practicante puede volver a presentarla antes de las 15:00.',
                ]);
            });

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Ocurrió un error al rechazar la evidencia.',
            ], 500);
        }
    }

    /**
     * Aprobar justificación de una falta.
     */
    public function validarJustificacion(Asistencia $asistencia, Request $request)
    {
        $data = $request->validate([
            'observacion' => 'nullable|string|max:1000',
        ]);

        try {
            $esTardanza = $asistencia->tipo === EstadoAsistenciaEnum::TARDANZA;

            $this->auditoriaJustificacionService->registrarAceptacion(
                $asistencia,
                $data['observacion'] ?? null
            );

            return response()->json([
                'message' => $esTardanza
                    ? 'La justificación ha sido aceptada. La tardanza se mantiene registrada.'
                    : 'La justificación ha sido aceptada correctamente.',
            ]);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Ocurrió un error al aprobar la justificación.',
            ], 500);
        }
    }

    /**
     * Rechazar justificación de una falta.
     */
    public function rechazarJustificacion(Asistencia $asistencia, Request $request)
    {
        $data = $request->validate([
            'observacion' => 'nullable|string|max:1000',
        ]);

        try {
            $esTardanza = $asistencia->tipo === EstadoAsistenciaEnum::TARDANZA;

            $this->auditoriaJustificacionService->registrarRechazo(
                $asistencia,
                $data['observacion'] ?? null
            );

            return response()->json([
                'message' => $esTardanza
                    ? 'La justificación ha sido rechazada. La tardanza se mantiene registrada.'
                    : 'La justificación ha sido rechazada. La asistencia quedó como falta.',
            ]);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Ocurrió un error al rechazar la justificación.',
            ], 500);
        }
    }

    /**
     * Actualizar evidencias pendientes.
     * La auditoría de evidencias se mantiene en su flujo original.
     */
    private function actualizarJustificaciones(
        Asistencia $asistencia,
        string $tipo,
        string $nuevoEstado,
        ?string $observacion
    ): int {
        $justificaciones = $asistencia->justificaciones()
            ->where('tipo', $tipo)
            ->where('estado', 'pendiente')
            ->get();

        foreach ($justificaciones as $justificacion) {
            $justificacion->estado = $nuevoEstado;
            $justificacion->observacion = $observacion;
            $justificacion->save();
        }

        return $justificaciones->count();
    }

    /**
     * Obtener el valor del enum o del estado.
     */
    private function obtenerEstado($estado): ?string
    {
        return $estado instanceof EstadoAsistenciaEnum
            ? $estado->value
            : $estado;
    }
}
