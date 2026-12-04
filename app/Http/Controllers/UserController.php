<?php

namespace App\Http\Controllers;

use App\Exceptions\DniLookupException;
use App\Http\Requests\AmpliarPeriodoRequest;
use App\Http\Requests\EditUser;
use App\Http\Requests\UserStoreRequest;
use App\Models\Area;
use App\Models\User;
use App\Services\DniLookupService;
use App\Services\PracticaService;
use App\Services\UserService;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpWord\TemplateProcessor;
use Yajra\DataTables\Facades\DataTables;

class UserController extends Controller implements HasMiddleware
{
    public function __construct(
        protected UserService $userService,
        protected PracticaService $practicaService
    ) {}

    public static function middleware()
    {
        return [
            new Middleware('can:read.users', only: ['index', 'data']),
            new Middleware('can:create.users', only: ['create', 'store']),
            new Middleware('can:edit.users', only: ['edit', 'update']),
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('admin.users.index');
    }

    public function data()
    {
        $query = User::with('roles')
            ->select([
                'id',
                'nombre',
                'email',
                'estado',
                'apellidos',
            ]);

        return DataTables::eloquent($query)
            ->filter(function ($query) {
                if (request()->filled('rol')) {
                    $query->whereHas('roles', function (Builder $q) {
                        $q->where('name', request('rol'));
                    });
                }
            }, true)
            ->addColumn(
                'acciones',
                fn (User $user) => view('admin.users.actions', [
                    'user' => $user,
                    'horasCompletadas' => $this->practicaService->horasCompletadas($user),
                ])->render()
            )
            ->rawColumns(['acciones'])
            ->toJson();
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $areas = Area::select('id', 'nombre')->get();
        $horasRequeridas = PracticaService::HORAS_REQUERIDAS;

        return view('admin.users.create', compact('areas', 'horasRequeridas'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(UserStoreRequest $request)
    {
        $data = $request->validated();
        try {
            DB::beginTransaction();
            $user = User::create($data);
            $user->assignRole($data['rol']);
            DB::commit();
            session()->flash('swal', [
                'message' => 'usuario Creado',
                'title' => 'Exito',
                'icon' => 'success',
            ]);

            return redirect()->route('admin.users.index');
        } catch (Exception $e) {
            DB::rollback();
            session()->flash('swal', [
                'message' => 'No se pudo crear al usuario'.$e->getMessage(),
                'title' => 'Fallido',
                'icon' => 'error',
            ]);

            return redirect()->route('admin.users.index');
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        $areas = Area::select(['id', 'nombre'])->get();
        $horasRequeridas = PracticaService::HORAS_REQUERIDAS;

        return view('admin.users.edit', compact('user', 'areas', 'horasRequeridas'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(EditUser $request, User $user)
    {
        $data = $request->validated();

        try {
            DB::beginTransaction();
            if (empty($data['password'])) {
                unset($data['password']);
            }

            // El rol no es un atributo del modelo: se sincroniza con Spatie.
            $rol = $data['rol'];
            unset($data['rol']);

            $user->update($data);

            // Sincronizar el rol permite cambiarlo desde la edición.
            $user->syncRoles($rol);

            DB::commit();
            session()->flash('swal', [
                'message' => 'Usuario Actualizado',
                'title' => 'Exito',
                'icon' => 'success',
            ]);

            return redirect()->route('admin.users.index');
        } catch (Exception $e) {
            DB::rollback();
            session()->flash('swal', [
                'message' => 'No se pudo actualizar al usuario'.$e->getMessage(),
                'title' => 'Fallido',
                'icon' => 'error',
            ]);

            return redirect()->route('admin.users.index');
        }
    }

    /**
     * Amplía el periodo de prácticas y registra la decisión administrativa.
     */
    public function ampliarPeriodo(AmpliarPeriodoRequest $request, User $user)
    {
        $data = $request->validated();

        $actualizado = $this->practicaService->ampliarFechaFin(
            $user,
            Carbon::parse($data['fecha_fin']),
            $data['motivo']
        );

        return redirect()->route('admin.dashboard')->with('swal', [
            'title' => 'Periodo ampliado',
            'message' => 'La nueva fecha de fin es '.$actualizado->fecha_fin->format('d/m/Y').'.',
            'icon' => 'success',
        ]);
    }

    /**
     * Consulta un DNI en el proveedor configurado sin exponer credenciales.
     */
    public function consultarDni(string $dni, DniLookupService $dniLookupService): JsonResponse
    {
        if (! preg_match('/^\d{8}$/', $dni)) {
            return response()->json([
                'success' => false,
                'message' => 'El DNI debe tener exactamente 8 dígitos.',
                'code' => 'invalid_input',
            ], 422);
        }

        try {
            return response()->json([
                'success' => true,
                'data' => $dniLookupService->consultar($dni),
            ]);
        } catch (DniLookupException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'code' => $exception->apiCode,
            ], $exception->responseStatus);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $user)
    {
        //
    }

    public function Status(User $user)
    {
        $user->estado = ! $user->estado;
        $user->save();

        return response()->json([
            'estado' => (bool) $user->fresh()->estado,
            'swal' => [
                'title' => 'Éxito',
                'message' => 'Estado cambiado con éxito',
                'icon' => 'success',
            ],
        ]);
    }

    public function getCertificate(Request $request, User $user)
    {
        // Un practicante solo puede generar su propio certificado.
        if (! auth()->user()->hasRole('admin') && $user->id !== auth()->id()) {
            abort(403);
        }

        // Una sola fuente de verdad para las asistencias contabilizables.
        $asistenciasValidas = $this->practicaService->asistenciasValidas(
            $this->practicaService->asistencias($user)
        );

        $segundos = $this->practicaService->segundosAcumulados($asistenciasValidas);

        $horas = intdiv($segundos, 3600);
        $minutos = intdiv($segundos % 3600, 60);

        $tiempo = $horas.' horas'.
            ($minutos > 0 ? " y {$minutos} minutos" : '');

        if (! $this->practicaService->horasCompletadas($user, $segundos)) {
            return redirect()
                ->route(auth()->user()->hasRole('admin') ? 'admin.users.index' : 'admin.dashboard')
                ->with('swal', [
                    'title' => 'Certificado no disponible',
                    'message' => 'El practicante todavía no ha completado las horas requeridas.',
                    'icon' => 'warning',
                ]);
        }

        $user->load('area');

        // Fechas de respaldo: primera y última asistencia válida.
        $fechas = $asistenciasValidas->map(
            fn ($a) => Carbon::parse($a->fecha)
        );

        // Periodo de prácticas: fechas configuradas del usuario; si no existen,
        // primera y última fecha de asistencia válida.
        $fechaInicio = $user->fecha_inicio ?? $fechas->min();
        $fechaFin = $user->fecha_fin ?? $fechas->max();

        $formato = 'd \d\e F \d\e Y';

        $template = new TemplateProcessor(
            storage_path('app/plantillas/certificado.docx')
        );

        $template->setValue(
            'nombre',
            mb_strtoupper($user->nombre.' '.$user->apellidos)
        );

        $template->setValue('area', $user->area->nombre ?? '________');

        $template->setValue(
            'fecha_inicio',
            $fechaInicio?->locale('es')->translatedFormat($formato) ?? '________'
        );

        $template->setValue(
            'fecha_fin',
            $fechaFin?->locale('es')->translatedFormat($formato) ?? '________'
        );

        $template->setValue('tiempo', $tiempo);

        $template->setValue(
            'fecha_emision',
            now()->locale('es')->translatedFormat($formato)
        );

        $template->setValue('dni', $user->dni ?: '________');

        File::ensureDirectoryExists(storage_path('app/temp'));

        $path = storage_path('app/temp/certificado_'.$user->id.'.docx');

        $template->saveAs($path);

        return response()
            ->download($path, 'certificado_'.$user->apellidos.'.docx')
            ->deleteFileAfterSend(true);
    }

    /**
     * El practicante genera (o consulta) su propio certificado.
     * La autorización se hace dentro de getCertificate.
     */
    public function miCertificado()
    {
        return $this->getCertificate(request(), auth()->user());
    }
}
