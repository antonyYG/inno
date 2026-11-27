<?php

namespace Database\Seeders;

use App\Models\Asistencia;
use App\Models\Justificacion;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class AsistenciaJustificacionSeeder extends Seeder
{
    use GeneraArchivosDemo;

    public function run(): void
    {
        $practicantes = User::role('practicante')
            ->where('estado', true)
            ->get();

        if ($practicantes->isEmpty()) {
            $this->command->warn('No existen practicantes activos para generar asistencias.');

            return;
        }

        $hoy = Carbon::now('America/Lima')->startOfDay();

        foreach ($practicantes as $practicante) {

            // Generar asistencias de los últimos 15 días laborables
            $diasGenerados = 0;
            $fecha = $hoy->copy()->subDay();

            while ($diasGenerados < 15) {

                // Excluir sábados y domingos
                if ($fecha->isWeekday()) {

                    $estado = fake()->randomElement([
                        'asistio',
                        'asistio',
                        'asistio',
                        'tardanza',
                        'falto',
                        'pendiente',
                    ]);

                    $horaInicio = null;
                    $horaFin = null;
                    $tiempoTrabajado = null;

                    if ($estado === 'asistio') {
                        $horaInicio = '08:00:00';
                        $horaFin = '13:00:00';
                        $tiempoTrabajado = '05:00:00';
                    }

                    if ($estado === 'tardanza') {
                        $horaInicio = '08:05:00';
                        $horaFin = '13:00:00';
                        $tiempoTrabajado = '04:55:00';
                    }

                    $asistencia = Asistencia::updateOrCreate(
                        [
                            'usuario_id' => $practicante->id,
                            'fecha' => $fecha->toDateString(),
                        ],
                        [
                            'hora_inicio' => $horaInicio,
                            'hora_fin' => $horaFin,
                            'tiempo_trabajado' => $tiempoTrabajado,
                            'tipo' => $estado,
                        ]
                    );

                    // Generar evidencia para asistencias y tardanzas
                    if (in_array($estado, ['asistio', 'tardanza'])) {

                        $descripcion = 'Evidencia de actividades realizadas durante la jornada de prácticas.';
                        $estadoEvidencia = fake()->randomElement([
                            'pendiente',
                            'aprobada',
                            'rechazada',
                        ]);
                        $rutaDemo = $this->archivoDemo(
                            $asistencia,
                            $fecha->toDateString(),
                            'evidencia',
                            $estadoEvidencia,
                            $descripcion
                        );

                        $justificacion = Justificacion::firstOrCreate(
                            [
                                'asistencia_id' => $asistencia->id,
                                'tipo' => 'evidencia',
                            ],
                            [
                                'descripcion' => $descripcion,
                                'archivo_path' => $rutaDemo,
                                'observacion' => null,
                                'estado' => $estadoEvidencia,
                                'fecha' => $fecha->toDateString(),
                            ]
                        );

                        $this->actualizarArchivoDemoSiEsGenerico($justificacion->id, $rutaDemo);
                    }

                    // Generar justificación para faltas y tardanzas
                    if (in_array($estado, ['falto', 'tardanza'])) {

                        $justificacionExistente = Justificacion::where(
                            'asistencia_id',
                            $asistencia->id
                        )
                            ->where('tipo', 'justificacion')
                            ->exists();

                        if (! $justificacionExistente) {

                            $descripcion = $estado === 'falto'
                                ? 'Solicito justificar mi inasistencia por motivos personales.'
                                : 'Solicito justificar mi tardanza por inconvenientes en el traslado.';
                            $rutaDemo = $this->archivoDemo(
                                $asistencia,
                                $fecha->toDateString(),
                                'justificacion',
                                'pendiente',
                                $descripcion
                            );

                            $justificacion = Justificacion::create([
                                'asistencia_id' => $asistencia->id,
                                'tipo' => 'justificacion',
                                'descripcion' => $descripcion,
                                'archivo_path' => $rutaDemo,
                                'observacion' => null,
                                'estado' => 'pendiente',
                                'fecha' => $fecha->toDateString(),
                            ]);

                            $this->actualizarArchivoDemoSiEsGenerico($justificacion->id, $rutaDemo);
                        }
                    }

                    $diasGenerados++;
                }

                $fecha->subDay();
            }
        }

        $this->command->info('Asistencias y justificaciones generadas correctamente.');
    }
}
