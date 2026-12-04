<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Asistencia;
use App\Models\User;

class DashboardService
{
    public function __construct(
        protected PracticaService $practicaService
    ) {}

    public function getDashboardAdmin(): array
    {
        $pracActivos = User::role('practicante')
            ->where('estado', true)
            ->count();

        $today = Asistencia::whereDate('fecha', today('America/Lima'));

        $attendaceToday = (clone $today)
            ->where('tipo', 'asistio')
            ->count();

        $tarToday = (clone $today)
            ->where('tipo', 'tardanza')
            ->count();

        $falToday = (clone $today)
            ->where('tipo', 'falto')
            ->count();

        $attendanceWeek = Asistencia::whereBetween('fecha', [
            today('America/Lima')->startOfWeek(),
            today('America/Lima')->endOfWeek(),
        ])
            ->selectRaw('fecha, tipo, COUNT(*) as total')
            ->groupBy('fecha', 'tipo')
            ->get();

        $areas = Area::select('id', 'nombre')
            ->withCount('users')
            ->get();

        $practicantes = User::role('practicante')
            ->select([
                'id',
                'nombre',
                'apellidos',
                'email',
                'fecha_inicio',
                'fecha_fin',
                'estado',
            ])
            ->get();

        return [
            'pracActivos' => $pracActivos,
            'tarToday' => $tarToday,
            'falToday' => $falToday,
            'attendaceToday' => $attendaceToday,
            'attendanceWeek' => $attendanceWeek,
            'areas' => $areas,
            'seguimientoPracticantes' => $this->practicaService->resumenMasivo($practicantes),
        ];
    }

    public function getDashboardPracticante(): array
    {
        $usuario = User::findOrFail(auth()->id());

        $query = Asistencia::where('usuario_id', $usuario->id)
            ->whereMonth('fecha', today('America/Lima')->month)
            ->whereYear('fecha', today('America/Lima')->year);

        $assitenciaMes = (clone $query)
            ->where('tipo', 'asistio')
            ->count();

        $tardanzasMes = (clone $query)
            ->where('tipo', 'tardanza')
            ->count();

        $faltasMes = (clone $query)
            ->where('tipo', 'falto')
            ->count();

        $asistenciToday = (clone $query)
            ->whereDate('fecha', today('America/Lima'))
            ->first();

        $asistenciaSemana = Asistencia::where('usuario_id', $usuario->id)
            ->whereBetween('fecha', [
                today('America/Lima')->startOfWeek(),
                today('America/Lima')->endOfWeek(),
            ])
            ->selectRaw('fecha, tipo, COUNT(*) as total')
            ->groupBy('fecha', 'tipo')
            ->get();

        return [
            'assitenciaMes' => $assitenciaMes,
            'tardanzasMes' => $tardanzasMes,
            'faltasMes' => $faltasMes,
            'asistenciToday' => $asistenciToday,
            'asistenciaSemana' => $asistenciaSemana,
            'seguimiento' => $this->practicaService->resumen($usuario),
        ];
    }
}
