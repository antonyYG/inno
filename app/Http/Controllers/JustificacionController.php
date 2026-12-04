<?php

namespace App\Http\Controllers;

use App\Enum\EstadoAsistenciaEnum;
use App\Models\Asistencia;
use App\Models\Justificacion;
use App\Models\User;
use App\Notifications\SolicitudPracticaNotification;
use App\Services\EvidenciaAsistenciaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class JustificacionController extends Controller
{
    public function __construct(
        protected EvidenciaAsistenciaService $evidenciaService
    ) {}
    // public function index()
    // {
    //     return view('admin.justificaciones.index');
    // }

    // public function data()
    // {
    //     $query = Justificacion::query()
    //         ->with('asistencia.usuario')
    //         ->select(['id', 'asistencia_id', 'fecha', 'tipo', 'estado']);

    //     return DataTables::eloquent($query)
    //         ->addColumn('usuario', fn ($justificacion) => trim(
    //             ($justificacion->asistencia?->usuario?->nombre ?? '').' '.
    //             ($justificacion->asistencia?->usuario?->apellidos ?? '')
    //         ) ?: 'Usuario desconocido')
    //         ->addColumn('acciones', fn ($justificacion) => view(
    //             'admin.justificaciones.actions',
    //             compact('justificacion')
    //         )->render())
    //         ->rawColumns(['acciones'])
    //         ->toJson();
    // }

    public function justificateAsistencia(Request $request, Asistencia $asistencia)
    {
        // Solo el dueño de la asistencia puede presentar su evidencia.
        if ($asistencia->usuario_id !== auth()->id()) {
            abort(403);
        }

        if ($this->evidenciaService->plazoVencido($asistencia)) {
            return back()->with(
                'error',
                'El plazo para presentar la evidencia venció a las 15:00 del día de la asistencia.'
            );
        }

        if (! $this->evidenciaService->puedePresentarEvidencia($asistencia)) {
            return back()->with(
                'error',
                'No puedes presentar una nueva evidencia para esta jornada.'
            );
        }

        $data = $request->validate([
            'archivo' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'descripcion' => 'required|string|max:500',
        ]);

        $justificacion = DB::transaction(function () use ($request, $asistencia, $data) {
            $bloqueada = Asistencia::query()
                ->whereKey($asistencia->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->evidenciaService->plazoVencido($bloqueada)) {
                return 'vencido';
            }

            if (! $this->evidenciaService->puedePresentarEvidencia($bloqueada)) {
                return 'no_disponible';
            }

            $archivoPath = $request->file('archivo')->store('evidencias', 'public');

            return $bloqueada->justificaciones()->create([
                'fecha' => now(),
                'archivo_path' => $archivoPath,
                'tipo' => 'evidencia',
                'estado' => 'pendiente',
                'descripcion' => $data['descripcion'],
            ]);
        });

        if (is_string($justificacion)) {
            return back()->with(
                'error',
                $justificacion === 'vencido'
                    ? 'El plazo para presentar la evidencia venció a las 15:00 del día de la asistencia.'
                    : 'Ya enviaste tu evidencia de esta jornada, espera su validación.'
            );
        }

        Notification::send(
            User::role('admin')->get(),
            new SolicitudPracticaNotification($justificacion)
        );

        session()->flash('swal', [
            'icon' => 'success',
            'title' => 'Evidencia enviada',
            'text' => 'Tu evidencia fue enviada, espera su validación.',
        ]);

        return redirect()->back();
    }

    public function justificateFalta(Request $request, Asistencia $asistencia)
    {
        // Solo el dueño de la asistencia puede justificarla.
        if ($asistencia->usuario_id !== auth()->id()) {
            abort(403);
        }

        // Solo se justifican faltas o tardanzas.
        if (! in_array($asistencia->tipo, [
            EstadoAsistenciaEnum::FALTO,
            EstadoAsistenciaEnum::TARDANZA,
        ], true)) {
            return back()->with(
                'error',
                'Solo puedes presentar una justificación cuando tienes una falta o una tardanza.'
            );
        }

        // No se permite otra justificación si ya hay una pendiente o aprobada.
        $yaEnviada = $asistencia->justificaciones()
            ->where('tipo', 'justificacion')
            ->whereIn('estado', ['pendiente', 'aprobada'])
            ->exists();

        if ($yaEnviada) {
            return back()->with(
                'error',
                'Ya enviaste tu justificación, espera su revisión.'
            );
        }

        $data = $request->validate([
            'evidencia' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'motivo' => 'required|string|max:1000',
        ]);

        $archivoPath = $request->file('evidencia')->store('justificaciones', 'public');

        $justificacion = $asistencia->justificaciones()->create([
            'fecha' => now(),
            'archivo_path' => $archivoPath,
            'tipo' => 'justificacion',
            'estado' => 'pendiente',
            'descripcion' => $data['motivo'],
        ]);

        Notification::send(
            User::role('admin')->get(),
            new SolicitudPracticaNotification($justificacion)
        );

        session()->flash('swal', [
            'icon' => 'success',
            'title' => 'Justificación enviada',
            'text' => 'Tu justificación fue enviada, espera su revisión.',
        ]);

        return redirect()->back();
    }
}
