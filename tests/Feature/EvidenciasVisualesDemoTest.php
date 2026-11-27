<?php

use App\Models\Justificacion;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

test('el seeder crea una imagen demostrativa distinta para cada registro', function () {
    $this->seed(DemoDataSeeder::class);

    $justificaciones = Justificacion::query()->orderBy('id')->get();

    expect($justificaciones)->toHaveCount(150)
        ->and($justificaciones->pluck('archivo_path')->unique()->count())->toBe(150)
        ->and($justificaciones->every(
            fn (Justificacion $justificacion) => str_starts_with($justificacion->archivo_path, 'evidencias/demo_real_')
        ))->toBeTrue();

    foreach ($justificaciones as $justificacion) {
        $ruta = $justificacion->archivo_path;

        expect(Storage::disk('public')->exists($ruta))->toBeTrue()
            ->and(Storage::disk('public')->url($ruta))->toContain('/storage/evidencias/demo_real_');

        $archivo = Storage::disk('public')->path($ruta);
        $dimensiones = getimagesize($archivo);

        expect($dimensiones)->not->toBeFalse()
            ->and($dimensiones[0])->toBeGreaterThan(600)
            ->and($dimensiones[1])->toBeGreaterThan(600)
            ->and(Storage::disk('public')->size($ruta))->toBeGreaterThan(10000);
    }
});

test('la escena generada corresponde al tipo de asistencia y justificacion', function () {
    $this->seed(DemoDataSeeder::class);

    $incoherentes = Justificacion::with('asistencia')->get()->filter(function (Justificacion $justificacion): bool {
        $prefijo = match (true) {
            $justificacion->tipo === 'evidencia' => 'evidencia',
            $justificacion->asistencia?->tipo?->value === 'tardanza' => 'tardanza',
            default => 'justificacion',
        };

        return ! str_starts_with(basename($justificacion->archivo_path), 'demo_real_'.$prefijo.'_');
    });

    expect($incoherentes)->toHaveCount(0)
        ->and(Justificacion::where('tipo', 'evidencia')->count())->toBeGreaterThan(0)
        ->and(Justificacion::where('tipo', 'justificacion')
            ->whereHas('asistencia', fn ($query) => $query->where('tipo', 'tardanza'))
            ->count())->toBeGreaterThan(0)
        ->and(Justificacion::where('tipo', 'justificacion')
            ->whereHas('asistencia', fn ($query) => $query->whereIn('tipo', ['falto', 'justificado']))
            ->count())->toBeGreaterThan(0);
});

test('administrador y practicante visualizan las evidencias desde el calendario', function () {
    $this->seed(DemoDataSeeder::class);

    $admin = User::where('email', 'pepe@gmail.com')->firstOrFail();
    $practicante = User::where('email', 'practicante@practicontrol.test')->firstOrFail();
    $carlos = User::where('email', 'carlos.ramirez@practicontrol.test')->firstOrFail();

    $eventosAdmin = collect($this->actingAs($admin)
        ->getJson(route('admin.calendar.data'))
        ->assertOk()
        ->json());

    $eventosPracticante = collect($this->actingAs($practicante)
        ->getJson(route('admin.calendar.data'))
        ->assertOk()
        ->json());

    $urls = function ($eventos) {
        return $eventos
            ->flatMap(fn (array $evento) => array_merge(
                $evento['extendedProps']['evidencias'],
                $evento['extendedProps']['justificaciones']
            ))
            ->pluck('url')
            ->filter();
    };

    $urlsAdmin = $urls($eventosAdmin);
    $urlsPracticante = $urls($eventosPracticante);

    $evidenciaPropia = Justificacion::whereHas(
        'asistencia',
        fn ($query) => $query->where('usuario_id', $practicante->id)
    )->firstOrFail();

    $evidenciaAjena = Justificacion::whereHas(
        'asistencia',
        fn ($query) => $query->where('usuario_id', $carlos->id)
    )->firstOrFail();

    expect($urlsAdmin)->not->toBeEmpty()
        ->and($urlsPracticante)->not->toBeEmpty()
        ->and($urlsAdmin->count())->toBeGreaterThan($urlsPracticante->count())
        ->and($urlsAdmin->every(fn (string $url) => str_contains($url, '/storage/evidencias/demo_real_')))->toBeTrue()
        ->and($urlsPracticante->every(fn (string $url) => str_contains($url, '/storage/evidencias/demo_real_')))->toBeTrue()
        ->and($urlsAdmin)->toContain(Storage::disk('public')->url($evidenciaPropia->archivo_path))
        ->and($urlsAdmin)->toContain(Storage::disk('public')->url($evidenciaAjena->archivo_path))
        ->and($urlsPracticante)->toContain(Storage::disk('public')->url($evidenciaPropia->archivo_path))
        ->and($urlsPracticante)->not->toContain(Storage::disk('public')->url($evidenciaAjena->archivo_path));
});
