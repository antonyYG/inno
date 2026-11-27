<?php

namespace Database\Seeders;

use App\Models\Asistencia;
use App\Models\Justificacion;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Genera archivos de demostración realistas y únicos para los seeders.
 *
 * Las evidencias son capturas simuladas de herramientas de desarrollo y los
 * documentos son ficticios, con marca visible "DOCUMENTO DE DEMOSTRACIÓN".
 * No consume servicios externos y cada registro recibe un archivo distinto.
 */
trait GeneraArchivosDemo
{
    /** @var array<int, string> */
    private array $escenasTrabajo = [
        'Código Laravel en Visual Studio Code',
        'Controlador Laravel en edición',
        'Panel administrativo de usuarios',
        'Dashboard empresarial de asistencias',
        'Formulario CRUD en funcionamiento',
        'Consulta SQL en phpMyAdmin',
        'Pruebas funcionales de una aplicación web',
        'Gestión de usuarios y roles',
        'Automatización de flujo en n8n',
        'Desarrollo de interfaz frontend',
    ];

    /** @var array<int, string> */
    private array $escenasFalta = [
        'Constancia ficticia de atención médica',
        'Certificado médico de demostración',
        'Comprobante ficticio de atención médica',
        'Solicitud de permiso personal',
        'Documento de justificación de ausencia',
    ];

    /** @var array<int, string> */
    private array $escenasTardanza = [
        'Incidencia ficticia de transporte público',
        'Congestión vehicular ilustrativa',
        'Comprobante médico de demostración',
        'Documento de incidencia personal',
        'Reporte ilustrativo de interrupción del transporte',
    ];

    /**
     * Crea —si no existe— un archivo único y devuelve la ruta relativa al disco public.
     */
    private function archivoDemo(
        Asistencia $asistencia,
        string $fecha,
        string $tipo,
        string $estado,
        string $motivo = ''
    ): string {
        $usuario = $asistencia->usuario;
        $esEvidencia = $tipo === 'evidencia';
        $esTardanza = $asistencia->tipo?->value === 'tardanza';

        if ($esEvidencia) {
            $escenas = $this->escenasTrabajo;
            $prefijo = 'evidencia';
        } elseif ($esTardanza) {
            $escenas = $this->escenasTardanza;
            $prefijo = 'tardanza';
        } else {
            $escenas = $this->escenasFalta;
            $prefijo = 'justificacion';
        }

        $clave = implode('|', [
            $asistencia->id,
            $asistencia->usuario_id,
            $fecha,
            $tipo,
            $estado,
            $motivo,
        ]);

        $indice = crc32($clave) % count($escenas);
        $escena = $escenas[$indice];
        $nombre = sprintf(
            'demo_real_%s_u%d_%s_%s_%02d.png',
            $prefijo,
            $asistencia->usuario_id,
            str_replace('-', '', $fecha),
            $estado,
            $asistencia->id
        );

        $ruta = 'evidencias/'.$nombre;

        if (! Storage::disk('public')->exists($ruta)) {
            $this->generarImagen(
                Storage::disk('public')->path($ruta),
                $escena,
                [
                    'titulo' => $escena,
                    'usuario' => $this->nombreDemo($usuario),
                    'fecha' => $fecha,
                    'estado' => $estado,
                    'tipo' => $tipo,
                    'motivo' => $motivo,
                    'codigo' => strtoupper(substr(md5($clave), 0, 8)),
                ]
            );
        }

        return $ruta;
    }

    /**
     * Actualiza evidencias antiguas generadas por versiones anteriores del seeder.
     */
    private function actualizarArchivoDemoSiEsGenerico(int $justificacionId, string $rutaDemo): void
    {
        $justificacion = Justificacion::find($justificacionId);

        if (! $justificacion) {
            return;
        }

        $archivo = (string) $justificacion->archivo_path;

        if (str_starts_with($archivo, 'evidencias/demo_real_')) {
            return;
        }

        if (! str_starts_with($archivo, 'evidencias/')) {
            return;
        }

        $justificacion->update(['archivo_path' => $rutaDemo]);
    }

    private function nombreDemo(?User $usuario): string
    {
        if (! $usuario) {
            return 'PRACTICANTE DEMO';
        }

        return mb_strtoupper(trim($usuario->nombre.' '.$usuario->apellidos)) ?: 'PRACTICANTE DEMO';
    }

    /**
     * @param  array<string, string>  $contexto
     */
    private function generarImagen(string $rutaAbsoluta, string $escena, array $contexto): void
    {
        if (! extension_loaded('gd')) {
            return;
        }

        $esDocumento = str_contains($escena, 'Constancia')
            || str_contains($escena, 'Certificado')
            || str_contains($escena, 'Comprobante')
            || str_contains($escena, 'Solicitud')
            || str_contains($escena, 'Documento')
            || str_contains($escena, 'Reporte');

        $ancho = $esDocumento ? 900 : 1200;
        $alto = $esDocumento ? 1150 : 800;

        $imagen = imagecreatetruecolor($ancho, $alto);
        imagefill($imagen, 0, 0, $this->color($imagen, $esDocumento ? 'F8FAFC' : 'E8EDF5'));

        if (str_contains($escena, 'Visual Studio Code') || str_contains($escena, 'Controlador Laravel')) {
            $this->dibujarEditor($imagen, $contexto, $escena);
        } elseif (str_contains($escena, 'Dashboard')) {
            $this->dibujarDashboard($imagen, $contexto);
        } elseif (str_contains($escena, 'SQL') || str_contains($escena, 'phpMyAdmin')) {
            $this->dibujarBaseDatos($imagen, $contexto);
        } elseif (str_contains($escena, 'n8n')) {
            $this->dibujarAutomatizacion($imagen, $contexto);
        } elseif (str_contains($escena, 'Pruebas')) {
            $this->dibujarPruebas($imagen, $contexto);
        } elseif ($esDocumento) {
            $this->dibujarDocumento($imagen, $contexto, $escena);
        } elseif (str_contains($escena, 'Congestión') || str_contains($escena, 'transporte')) {
            $this->dibujarIncidenciaTransporte($imagen, $contexto, $escena);
        } else {
            $this->dibujarPanel($imagen, $contexto, $escena);
        }

        $directorio = dirname($rutaAbsoluta);

        if (! is_dir($directorio)) {
            mkdir($directorio, 0755, true);
        }

        imagepng($imagen, $rutaAbsoluta);
        imagedestroy($imagen);
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function dibujarEditor($imagen, array $contexto, string $escena): void
    {
        $this->rect($imagen, 0, 0, 1199, 44, '1E1E2E');
        $this->texto($imagen, 20, 13, 'Visual Studio Code', 16, 'FFFFFF');
        $this->texto($imagen, 190, 13, 'practi-control-demo — Laravel', 14, 'A6ADC8');

        $this->rect($imagen, 0, 44, 240, 799, '181825');
        $this->texto($imagen, 18, 72, 'EXPLORADOR', 12, 'A6ADC8');
        $this->texto($imagen, 24, 108, 'app', 14, 'CDD6F4');
        $this->texto($imagen, 42, 138, 'Http', 14, 'CDD6F4');
        $this->texto($imagen, 42, 168, 'Controllers', 14, '89B4FA');
        $this->texto($imagen, 42, 198, 'Requests', 14, '89B4FA');
        $this->texto($imagen, 24, 228, 'Models', 14, '89B4FA');
        $this->texto($imagen, 24, 258, 'Services', 14, '89B4FA');
        $this->texto($imagen, 24, 288, 'routes', 14, 'CDD6F4');
        $this->texto($imagen, 24, 318, 'resources', 14, 'CDD6F4');

        $this->rect($imagen, 240, 44, 1199, 620, '11111B');
        $this->rect($imagen, 240, 44, 1199, 76, '1E1E2E');
        $this->texto($imagen, 260, 54, str_contains($escena, 'Controlador') ? 'AsistenciaController.php' : 'UserController.php', 14, 'F9E2AF');

        $codigo = str_contains($escena, 'Controlador')
            ? [
                '<?php',
                'namespace App\\Http\\Controllers;',
                '',
                'class AsistenciaController extends Controller',
                '{',
                '    public function store(Request $request)',
                '    {',
                '        $datos = $request->validated();',
                '        $asistencia = Asistencia::create($datos);',
                '        activity()->log("Asistencia registrada");',
                '        return redirect()->route("asistencias.index");',
                '    }',
                '}',
            ]
            : [
                '<?php',
                'use Illuminate\\Support\\Facades\\Route;',
                '',
                'Route::middleware(["web", "auth"])->group(function () {',
                '    Route::get("/dashboard", DashboardController::class);',
                '    Route::resource("users", UserController::class);',
                '    Route::get("/calendar", CalendarController::class);',
                '});',
                '',
                '// PractiControl · entorno de demostración',
            ];

        $colores = ['C9A0FF', '89B4FA', 'A6ADC8', 'A6E3A1', 'A6ADC8', 'F9E2AF', 'F9E2AF', 'CDD6F4', 'CDD6F4', 'CDD6F4', 'CDD6F4', 'A6ADC8', 'A6ADC8'];

        foreach ($codigo as $i => $linea) {
            $y = 100 + $i * 34;
            $this->texto($imagen, 258, $y, str_pad((string) ($i + 1), 2, ' ', STR_PAD_LEFT), 13, '585B70');
            $this->texto($imagen, 310, $y, $linea, 15, $colores[$i % count($colores)]);
        }

        $this->rect($imagen, 240, 620, 1199, 799, '181825');
        $this->texto($imagen, 260, 646, 'TERMINAL', 12, 'A6ADC8');
        $this->texto($imagen, 260, 682, '$ php artisan migrate --seed', 15, 'A6E3A1');
        $this->texto($imagen, 260, 714, 'Seeding: DatabaseSeeder ... DONE', 14, 'CDD6F4');
        $this->texto($imagen, 260, 746, 'PractiControl demo listo para validación', 14, '89B4FA');
        $this->pieContexto($imagen, $contexto, 'CDD6F4');
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function dibujarPanel($imagen, array $contexto, string $escena): void
    {
        $this->rect($imagen, 0, 0, 1199, 55, '020830');
        $this->texto($imagen, 22, 16, 'PractiControl', 20, 'FFFFFF');
        $this->texto($imagen, 160, 20, str_contains($escena, 'CRUD') ? 'Formulario de usuario' : 'Administración', 14, 'C7D2FE');

        $this->rect($imagen, 0, 55, 230, 799, 'F1F5F9');
        $menus = ['Dashboard', 'Usuarios', 'Asistencias', 'Justificaciones', 'Reportes', 'Configuración'];
        foreach ($menus as $i => $menu) {
            if ($i === 1) {
                $this->rect($imagen, 12, 88 + $i * 50, 218, 128 + $i * 50, 'E0E7FF');
            }
            $this->texto($imagen, 26, 102 + $i * 50, $menu, 15, $i === 1 ? '3730A3' : '475569');
        }

        $this->rect($imagen, 258, 88, 1168, 150, 'FFFFFF');
        $this->texto($imagen, 282, 112, str_contains($escena, 'CRUD') ? 'Nuevo usuario' : 'Listado de usuarios', 22, '0F172A');
        $this->texto($imagen, 282, 152, 'Gestión interna · datos ficticios de demostración', 14, '64748B');
        $this->rect($imagen, 1010, 112, 1144, 150, '4F46E5');
        $this->texto($imagen, 1035, 128, 'Guardar', 15, 'FFFFFF');

        if (str_contains($escena, 'CRUD')) {
            $campos = ['Nombre', 'Correo electrónico', 'Rol', 'Área', 'Fecha de inicio'];
            foreach ($campos as $i => $campo) {
                $y = 190 + $i * 72;
                $this->texto($imagen, 282, $y, $campo, 14, '334155');
                $this->rect($imagen, 282, $y + 12, 800, $y + 52, 'FFFFFF');
                $this->rect($imagen, 282, $y + 12, 283, $y + 52, 'CBD5E1');
                $this->rect($imagen, 282, $y + 52, 800, $y + 53, 'CBD5E1');
            }
        } else {
            $this->rect($imagen, 258, 172, 1168, 220, 'FFFFFF');
            $this->rect($imagen, 278, 186, 500, 208, 'E2E8F0');
            $this->texto($imagen, 292, 193, 'Buscar usuario...', 13, '64748B');
            $this->rect($imagen, 258, 232, 1168, 280, 'EEF2FF');
            $columnas = ['USUARIO', 'ROL', 'ÁREA', 'ESTADO', 'ACCIONES'];
            $x = 282;
            foreach ($columnas as $columna) {
                $this->texto($imagen, $x, 250, $columna, 12, '4338CA');
                $x += 180;
            }
            $filas = [
                ['Lucía Fernández', 'Practicante', 'Desarrollo', 'Activo'],
                ['Mario Castillo', 'Practicante', 'Sistemas', 'Activo'],
                ['Sofía Mendoza', 'Practicante', 'Diseño', 'Pendiente'],
                ['Daniel Quispe', 'Practicante', 'Soporte', 'Activo'],
            ];
            foreach ($filas as $i => $fila) {
                $y = 310 + $i * 78;
                $this->rect($imagen, 258, $y - 18, 1168, $y + 48, $i % 2 === 0 ? 'FFFFFF' : 'F8FAFC');
                $x = 282;
                foreach ($fila as $valor) {
                    $this->texto($imagen, $x, $y, $valor, 14, '334155');
                    $x += 180;
                }
                $this->rect($imagen, 1060, $y - 8, 1130, $y + 22, 'E0E7FF');
                $this->texto($imagen, 1078, $y, 'Ver', 13, '4338CA');
            }
        }

        $this->pieContexto($imagen, $contexto, '334155');
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function dibujarDashboard($imagen, array $contexto): void
    {
        $this->rect($imagen, 0, 0, 1199, 60, '0F172A');
        $this->texto($imagen, 24, 18, 'PractiControl · Dashboard', 20, 'FFFFFF');
        $this->texto($imagen, 1010, 24, 'NOVIEMBRE 2026', 13, 'CBD5E1');

        $tarjetas = [
            ['Asistencias', '482', '16A34A'],
            ['Horas registradas', '2,410', '2563EB'],
            ['Pendientes', '12', 'D97706'],
            ['Justificaciones', '9', '7C3AED'],
        ];

        foreach ($tarjetas as $i => $tarjeta) {
            $x = 24 + $i * 292;
            $this->rect($imagen, $x, 90, $x + 270, 210, 'FFFFFF');
            $this->rect($imagen, $x, 90, $x + 270, 96, $tarjeta[2]);
            $this->texto($imagen, $x + 20, 124, $tarjeta[0], 14, '64748B');
            $this->texto($imagen, $x + 20, 160, $tarjeta[1], 32, '0F172A');
        }

        $this->rect($imagen, 24, 236, 800, 620, 'FFFFFF');
        $this->texto($imagen, 48, 266, 'Horas por semana', 18, '0F172A');
        $this->rect($imagen, 48, 560, 776, 562, 'CBD5E1');
        $barras = [180, 260, 220, 310, 280];
        foreach ($barras as $i => $altura) {
            $x = 90 + $i * 132;
            $this->rect($imagen, $x, 560 - $altura, $x + 70, 560, '4F46E5');
            $this->texto($imagen, $x + 18, 580, 'S'.($i + 1), 13, '64748B');
        }

        $this->rect($imagen, 824, 236, 1176, 620, 'FFFFFF');
        $this->texto($imagen, 848, 266, 'Estado de revisiones', 18, '0F172A');
        $estados = [['Aprobadas', '7C3AED'], ['Pendientes', 'F59E0B'], ['Rechazadas', 'DC2626']];
        foreach ($estados as $i => $estado) {
            $y = 320 + $i * 90;
            $this->rect($imagen, 848, $y, 872, $y + 24, $estado[1]);
            $this->texto($imagen, 888, $y + 2, $estado[0], 15, '334155');
        }

        $this->pieContexto($imagen, $contexto, '334155');
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function dibujarBaseDatos($imagen, array $contexto): void
    {
        $this->rect($imagen, 0, 0, 1199, 52, '2D3748');
        $this->texto($imagen, 24, 15, 'phpMyAdmin · localhost', 18, 'FFFFFF');
        $this->rect($imagen, 0, 52, 270, 799, 'F7FAFC');
        $this->texto($imagen, 20, 84, 'BASE DE DATOS: inno', 13, '2D3748');
        $tablas = ['areas', 'asistencias', 'justificaciones', ' usuarios', 'roles'];
        foreach ($tablas as $i => $tabla) {
            $this->texto($imagen, 28, 130 + $i * 42, trim($tabla), 15, '2B6CB0');
        }

        $this->rect($imagen, 290, 80, 1176, 260, 'FFFFFF');
        $this->texto($imagen, 312, 106, 'Consulta SQL', 16, '2D3748');
        $this->rect($imagen, 312, 140, 1154, 214, '1A202C');
        $this->texto($imagen, 330, 162, 'SELECT u.nombre, a.fecha, a.tipo', 15, '68D391');
        $this->texto($imagen, 330, 190, 'FROM usuarios u JOIN asistencias a ON a.usuario_id = u.id;', 14, 'CBD5E1');

        $this->rect($imagen, 290, 284, 1176, 742, 'FFFFFF');
        $this->texto($imagen, 312, 310, 'Resultados', 16, '2D3748');
        $this->rect($imagen, 312, 344, 1154, 386, 'EDF2F7');
        $this->texto($imagen, 330, 358, 'nombre', 13, '2B6CB0');
        $this->texto($imagen, 610, 358, 'fecha', 13, '2B6CB0');
        $this->texto($imagen, 830, 358, 'tipo', 13, '2B6CB0');
        $filas = [
            ['Practican te Demo', '2026-11-02', 'asistio'],
            ['Practican te Demo', '2026-11-04', 'tardanza'],
            ['Practican te Demo', '2026-11-10', 'falto'],
            ['Practican te Demo', '2026-11-11', 'justificado'],
        ];
        foreach ($filas as $i => $fila) {
            $y = 410 + $i * 62;
            $this->rect($imagen, 312, $y - 16, 1154, $y + 32, $i % 2 === 0 ? 'FFFFFF' : 'F7FAFC');
            $this->texto($imagen, 330, $y, $fila[0], 14, '2D3748');
            $this->texto($imagen, 610, $y, $fila[1], 14, '2D3748');
            $this->texto($imagen, 830, $y, $fila[2], 14, '2D3748');
        }

        $this->pieContexto($imagen, $contexto, '2D3748');
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function dibujarAutomatizacion($imagen, array $contexto): void
    {
        $this->rect($imagen, 0, 0, 1199, 56, '1E1E1E');
        $this->texto($imagen, 24, 18, 'n8n · Flujo de demostración', 19, 'FFFFFF');
        $this->rect($imagen, 0, 56, 1199, 799, 'F5F5F5');

        for ($x = 80; $x < 1200; $x += 40) {
            $this->linea($imagen, $x, 56, $x, 799, 'E5E7EB');
        }
        for ($y = 80; $y < 800; $y += 40) {
            $this->linea($imagen, 0, $y, 1199, $y, 'E5E7EB');
        }

        $nodos = [
            [90, 280, 'Schedule', 'FF6B2C', 'Cada día 09:00'],
            [390, 280, 'HTTP Request', '3E79E6', 'GET /asistencias'],
            [690, 280, 'Condition', '8B5CF6', 'estado = pendiente'],
            [990, 280, 'Send Email', '10B981', 'Coordinación'],
        ];

        foreach ($nodos as $i => $nodo) {
            if ($i < count($nodos) - 1) {
                $this->linea($imagen, $nodo[0] + 180, 336, $nodos[$i + 1][0], 336, '94A3B8');
            }
            $this->rect($imagen, $nodo[0], 270, $nodo[0] + 180, 402, 'FFFFFF');
            $this->rect($imagen, $nodo[0], 270, $nodo[0] + 180, 310, $nodo[2]);
            $this->texto($imagen, $nodo[0] + 18, 282, $nodo[2], 15, 'FFFFFF');
            $this->texto($imagen, $nodo[0] + 18, 330, $nodo[3], 13, '334155');
            $this->rect($imagen, $nodo[0] + 18, 360, $nodo[0] + 162, 388, 'F1F5F9');
            $this->texto($imagen, $nodo[0] + 28, 368, 'Demo workflow', 12, '64748B');
        }

        $this->rect($imagen, 90, 500, 620, 720, 'FFFFFF');
        $this->texto($imagen, 116, 530, 'Execution log', 18, '1F2937');
        $this->texto($imagen, 116, 578, 'OK  Schedule triggered', 14, '059669');
        $this->texto($imagen, 116, 614, 'OK  HTTP 200 · 12 registros', 14, '059669');
        $this->texto($imagen, 116, 650, 'OK  Condition evaluada', 14, '059669');
        $this->texto($imagen, 116, 686, 'OK  Notificación enviada', 14, '059669');

        $this->pieContexto($imagen, $contexto, '334155');
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function dibujarPruebas($imagen, array $contexto): void
    {
        $this->rect($imagen, 0, 0, 1199, 52, 'E2E8F0');
        $this->texto($imagen, 22, 16, 'QA ·(pruebas funcionales)', 17, '1E293B');
        $this->rect($imagen, 22, 78, 700, 720, 'FFFFFF');
        $this->texto($imagen, 48, 110, 'Formulario de asistencia', 18, '0F172A');
        $campos = ['Usuario', 'Fecha', 'Tipo de jornada', 'Observación'];
        foreach ($campos as $i => $campo) {
            $y = 170 + $i * 92;
            $this->texto($imagen, 48, $y, $campo, 14, '475569');
            $this->rect($imagen, 48, $y + 18, 660, $y + 60, 'F8FAFC');
            $this->rect($imagen, 48, $y + 18, 49, $y + 60, 'CBD5E1');
            $this->rect($imagen, 48, $y + 60, 660, $y + 61, 'CBD5E1');
        }
        $this->rect($imagen, 48, 560, 220, 606, '16A34A');
        $this->texto($imagen, 82, 574, 'Guardar', 15, 'FFFFFF');

        $this->rect($imagen, 730, 78, 1176, 720, '0F172A');
        $this->texto($imagen, 756, 112, 'Test runner', 18, 'E2E8F0');
        $pruebas = [
            'registra asistencia válida',
            'valida DNI de 8 dígitos',
            'rechaza evidencia duplicada',
            'aprueba justificación de falta',
            'conserva registros existentes',
        ];
        foreach ($pruebas as $i => $prueba) {
            $y = 172 + $i * 78;
            $this->rect($imagen, 756, $y, 784, $y + 28, '16A34A');
            $this->texto($imagen, 762, $y + 2, '✓', 15, 'FFFFFF');
            $this->texto($imagen, 802, $y + 2, $prueba, 14, 'CBD5E1');
        }
        $this->texto($imagen, 756, 640, '5 passed · 0 failed', 16, '4ADE80');

        $this->pieContexto($imagen, $contexto, '0F172A');
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function dibujarDocumento($imagen, array $contexto, string $escena): void
    {
        $this->rect($imagen, 0, 0, 899, 92, '17365D');
        $this->rect($imagen, 0, 92, 899, 100, 'D97706');
        $this->texto($imagen, 40, 30, 'CRUD AGENCY S.A.C.', 24, 'FFFFFF');
        $this->texto($imagen, 40, 66, 'Documento ficticio de demostración', 14, 'C7D2FE');

        $this->rect($imagen, 40, 130, 859, 1080, 'FFFFFF');
        $this->rect($imagen, 40, 130, 43, 1080, 'CBD5E1');
        $this->rect($imagen, 856, 130, 859, 1080, 'CBD5E1');

        $this->texto($imagen, 80, 170, mb_strtoupper($escena), 22, '1E293B');
        $this->linea($imagen, 80, 210, 820, 210, 'CBD5E1');

        $lineas = [
            'Código de registro: '.$contexto['codigo'],
            'Persona: PERSONA DEMO',
            'Documento: 00000000 (ficticio)',
            'Fecha de emisión: '.$contexto['fecha'],
            'Estado del trámite: '.ucfirst($contexto['estado']),
            'Responsable: Coordinación de Demostración',
        ];

        $y = 260;
        foreach ($lineas as $linea) {
            $this->texto($imagen, 80, $y, $linea, 16, '334155');
            $this->linea($imagen, 80, $y + 24, 820, $y + 24, 'E2E8F0');
            $y += 58;
        }

        $parrafos = str_contains($escena, 'médic') || str_contains($escena, 'atención')
            ? [
                'Se emite el presente documento con fines exclusivos de demostración',
                'dentro del sistema PractiControl. La información es inventada y no',
                'corresponde a ninguna persona, institución ni profesional real.',
            ]
            : [
                'La presente solicitud forma parte de un escenario de prueba para',
                'validar flujos de justificación en PractiControl. No constituye',
                'un documento oficial ni contiene datos personales auténticos.',
            ];

        $this->texto($imagen, 80, 660, 'Observaciones', 17, '1E293B');
        foreach ($parrafos as $i => $parrafo) {
            $this->texto($imagen, 80, 706 + $i * 36, $parrafo, 14, '475569');
        }

        $this->rect($imagen, 80, 900, 820, 946, 'EEF2FF');
        $this->texto($imagen, 100, 916, 'DOCUMENTO DE DEMOSTRACIÓN · SIN VALIDEZ OFICIAL', 15, '3730A3');
        $this->texto($imagen, 100, 1004, 'PractiControl · datos ficticios generados para seeders', 14, '64748B');

        $this->marcaAgua($imagen, 'DEMOSTRACIÓN');
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function dibujarIncidenciaTransporte($imagen, array $contexto, string $escena): void
    {
        $this->rect($imagen, 0, 0, 899, 92, '7C2D12');
        $this->texto($imagen, 36, 30, 'REPORTE DE INCIDENCIA · DEMO', 23, 'FFFFFF');
        $this->texto($imagen, 36, 66, 'Registro ilustrativo para PractiControl', 14, 'FED7AA');

        $this->rect($imagen, 30, 120, 869, 700, 'FFFFFF');
        $this->texto($imagen, 64, 156, mb_strtoupper($escena), 20, '431407');
        $this->linea($imagen, 64, 194, 836, 194, 'FED7AA');

        if (str_contains($escena, 'Congestión')) {
            $this->rect($imagen, 64, 230, 836, 520, 'DBEAFE');
            $this->rect($imagen, 64, 470, 836, 520, '4B5563');
            for ($i = 0; $i < 6; $i++) {
                $x = 100 + $i * 125;
                $this->rect($imagen, $x, 360, $x + 90, 470, $i % 2 === 0 ? 'DC2626' : '2563EB');
                $this->rect($imagen, $x + 14, 380, $x + 76, 420, 'BFDBFE');
            }
            $this->texto($imagen, 100, 548, 'Tráfico denso · demora estimada: 35 minutos', 16, '334155');
        } elseif (str_contains($escena, 'transporte')) {
            $this->rect($imagen, 64, 230, 836, 520, '1E293B');
            $this->rect($imagen, 100, 270, 800, 470, '0F172A');
            $this->rect($imagen, 150, 310, 750, 420, '1D4ED8');
            $this->texto($imagen, 190, 350, 'LÍNEA 1 · DEMO', 24, 'FFFFFF');
            $this->texto($imagen, 190, 392, 'Servicio con demora por incidencia ficticia', 16, 'DBEAFE');
            $this->texto($imagen, 100, 548, 'Panel de estación · información simulada', 16, '334155');
        } else {
            $this->rect($imagen, 64, 230, 836, 520, 'FFFBEB');
            $this->texto($imagen, 100, 270, 'Motivo registrado', 16, '92400E');
            $this->texto($imagen, 100, 316, 'Incidencia personal de demostración', 19, '451A03');
            $this->texto($imagen, 100, 370, 'Código: '.$contexto['codigo'], 16, '78716C');
            $this->texto($imagen, 100, 414, 'Fecha: '.$contexto['fecha'], 16, '78716C');
            $this->texto($imagen, 100, 458, 'Seguimiento: '.ucfirst($contexto['estado']), 16, '78716C');
        }

        $this->rect($imagen, 30, 730, 869, 1080, 'FFFFFF');
        $this->texto($imagen, 64, 770, 'Datos del registro', 18, '431407');
        $this->texto($imagen, 64, 820, 'Usuario: '.$contexto['usuario'], 15, '475569');
        $this->texto($imagen, 64, 860, 'Fecha: '.$contexto['fecha'], 15, '475569');
        $this->texto($imagen, 64, 900, 'Estado: '.ucfirst($contexto['estado']), 15, '475569');
        $this->rect($imagen, 64, 960, 836, 1004, 'FEF3C7');
        $this->texto($imagen, 84, 974, 'DOCUMENTO DE DEMOSTRACIÓN · SIN VALIDEZ OFICIAL', 14, '92400E');

        $this->marcaAgua($imagen, 'DEMO');
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function pieContexto($imagen, array $contexto, string $color): void
    {
        $this->rect($imagen, 0, 770, 1199, 799, '0F172A');
        $this->texto($imagen, 22, 780, 'PractiControl · DEMO · '.$contexto['usuario'].' · '.$contexto['fecha'].' · '.$contexto['codigo'], 12, $color);
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function marcaAgua($imagen, string $texto): void
    {
        $font = $this->fuente(58);

        if ($font === null) {
            return;
        }

        $color = imagecolorallocatealpha($imagen, 120, 130, 150, 80);
        imagettftext($imagen, 58, 35, 150, 760, $color, $font, $texto);
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function rect($imagen, int $x1, int $y1, int $x2, int $y2, string $hex): void
    {
        imagefilledrectangle($imagen, $x1, $y1, $x2, $y2, $this->color($imagen, $hex));
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function linea($imagen, int $x1, int $y1, int $x2, int $y2, string $hex): void
    {
        imageline($imagen, $x1, $y1, $x2, $y2, $this->color($imagen, $hex));
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function texto($imagen, int $x, int $y, string $texto, int $tamano, string $hex): void
    {
        $color = $this->color($imagen, $hex);
        $font = $this->fuente($tamano);

        if ($font !== null) {
            imagettftext($imagen, $tamano, 0, $x, $y + $tamano, $color, $font, $texto);

            return;
        }

        imagestring($imagen, min(5, max(1, intdiv($tamano, 4))), $x, $y, $texto, $color);
    }

    /**
     * @param  resource|\GdImage  $imagen
     */
    private function color($imagen, string $hex): int
    {
        $hex = ltrim($hex, '#');
        $rojo = hexdec(substr($hex, 0, 2));
        $verde = hexdec(substr($hex, 2, 2));
        $azul = hexdec(substr($hex, 4, 2));

        return imagecolorallocate($imagen, (int) $rojo, (int) $verde, (int) $azul);
    }

    private function fuente(int $tamano): ?string
    {
        foreach (['C:/Windows/Fonts/arial.ttf', 'C:/Windows/Fonts/segoeui.ttf'] as $ruta) {
            if (file_exists($ruta)) {
                return $ruta;
            }
        }

        return null;
    }
}
