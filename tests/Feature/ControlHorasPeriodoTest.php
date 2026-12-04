<?php

use App\Enum\EstadoAsistenciaEnum;
use App\Enum\EstadoPeriodoPracticaEnum;
use App\Models\Asistencia;
use App\Models\Justificacion;
use App\Models\User;
use App\Services\PracticaService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 1, 12, 0, 0, 'America/Lima'));
});

afterEach(function () {
    $this->travelBack();
});

/**
 * @return array<string, mixed>
 */
function seguimientoDe(User $usuario): array
{
    return app(PracticaService::class)->resumen($usuario);
}

it('un practicante con 200 horas tiene 160 horas restantes', function () {
    $usuario = crearPracticante([
        'fecha_inicio' => '2026-01-05',
        'fecha_fin' => '2026-12-31',
    ]);

    crearJornadasRegistradas($usuario, 40);

    $seguimiento = seguimientoDe($usuario);

    expect($seguimiento['segundos_acumulados'])->toBe(720000)
        ->and($seguimiento['horas_acumuladas'])->toBe('200:00')
        ->and($seguimiento['horas_restantes'])->toBe('160:00')
        ->and($seguimiento['segundos_restantes'])->toBe(576000)
        ->and($seguimiento['porcentaje'])->toBe(55.56);
});

it('un practicante con 360 horas aparece como horas completadas', function () {
    $usuario = crearPracticante([
        'fecha_inicio' => '2026-01-05',
        'fecha_fin' => '2026-12-31',
    ]);

    crearJornadasRegistradas($usuario, 72);

    $seguimiento = seguimientoDe($usuario);

    expect($seguimiento['segundos_acumulados'])->toBe(PracticaService::HORAS_REQUERIDAS * 3600)
        ->and($seguimiento['horas_acumuladas'])->toBe('360:00')
        ->and($seguimiento['horas_restantes'])->toBe('00:00')
        ->and($seguimiento['porcentaje'])->toBe(100.0)
        ->and($seguimiento['horas_completadas'])->toBeTrue()
        ->and($seguimiento['estado_periodo'])->toBe(EstadoPeriodoPracticaEnum::HORAS_COMPLETADAS->value);
});

it('una asistencia pendiente no suma horas', function () {
    $usuario = crearPracticante([
        'fecha_inicio' => '2026-11-02',
        'fecha_fin' => '2026-12-31',
    ]);

    crearAsistenciaRegistrada($usuario, '2026-11-03', '05:00:00', EstadoAsistenciaEnum::PENDIENTE);

    $seguimiento = seguimientoDe($usuario);

    expect($seguimiento['segundos_acumulados'])->toBe(0)
        ->and($seguimiento['dias_pendientes_revision'])->toBe(1);
});

it('una falta no suma horas', function () {
    $usuario = crearPracticante([
        'fecha_inicio' => '2026-11-02',
        'fecha_fin' => '2026-12-31',
    ]);

    crearAsistenciaRegistrada($usuario, '2026-11-03', '05:00:00', EstadoAsistenciaEnum::FALTO);

    $seguimiento = seguimientoDe($usuario);

    expect($seguimiento['segundos_acumulados'])->toBe(0)
        ->and($seguimiento['dias_faltas'])->toBe(1)
        ->and($seguimiento['dias_ampliacion_recomendados'])->toBe(1);
});

it('una justificacion aprobada no suma horas trabajadas', function () {
    $usuario = crearPracticante([
        'fecha_inicio' => '2026-11-02',
        'fecha_fin' => '2026-12-31',
    ]);

    $justificada = crearAsistenciaRegistrada(
        $usuario,
        '2026-11-04',
        '05:00:00',
        EstadoAsistenciaEnum::JUSTIFICADO
    );

    Justificacion::create([
        'asistencia_id' => $justificada->id,
        'descripcion' => 'Motivo aprobado',
        'archivo_path' => 'evidencias/prueba.pdf',
        'estado' => 'aprobada',
        'tipo' => 'justificacion',
        'fecha' => '2026-11-04',
    ]);

    $seguimiento = seguimientoDe($usuario);

    expect($seguimiento['segundos_acumulados'])->toBe(0)
        ->and($seguimiento['dias_justificados'])->toBe(1)
        ->and($seguimiento['dias_faltas'])->toBe(0);
});

it('no cuenta dos veces una misma asistencia', function () {
    $usuario = crearPracticante([
        'fecha_inicio' => '2026-11-02',
        'fecha_fin' => '2026-12-31',
    ]);

    $asistencia = crearAsistenciaRegistrada($usuario, '2026-11-03', '05:00:00');

    $segundos = app(PracticaService::class)->segundosAcumulados(
        new Collection([$asistencia, $asistencia->fresh()])
    );

    expect($segundos)->toBe(18000)
        ->and(Asistencia::count())->toBe(1);
});

it('un practicante no accede antes de su fecha de inicio', function () {
    $usuario = crearPracticante([
        'fecha_inicio' => '2026-12-02',
        'fecha_fin' => '2026-12-31',
    ]);

    $this->actingAs($usuario)
        ->get(route('admin.dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();

    expect(app(PracticaService::class)->puedeAcceder($usuario))->toBeFalse()
        ->and(app(PracticaService::class)->estado($usuario)->value)
        ->toBe(EstadoPeriodoPracticaEnum::FUERA_DE_PERIODO->value);
});

it('un practicante con fecha de fin vencida y horas incompletas queda pendiente de revision', function () {
    $usuario = crearPracticante([
        'fecha_inicio' => '2026-11-02',
        'fecha_fin' => '2026-11-30',
    ]);

    crearJornadasRegistradas($usuario, 10);

    $seguimiento = seguimientoDe($usuario);

    expect($seguimiento['estado_periodo'])->toBe(EstadoPeriodoPracticaEnum::PENDIENTE_REVISION->value)
        ->and($seguimiento['horas_completadas'])->toBeFalse()
        ->and($seguimiento['necesita_ampliacion'])->toBeTrue();

    $this->actingAs($usuario)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('pendiente de revisión administrativa', false);
});

it('un administrador puede ampliar la fecha de fin', function () {
    $admin = crearUsuario([], 'admin');
    $practicante = crearPracticante([
        'fecha_inicio' => '2026-11-02',
        'fecha_fin' => '2026-11-30',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.users.ampliar-periodo', $practicante), [
            'fecha_fin' => '2026-12-31',
            'motivo' => 'Se otorgan días adicionales por faltas registradas.',
        ])
        ->assertRedirect(route('admin.dashboard'));

    expect($practicante->fresh()->fecha_fin->toDateString())->toBe('2026-12-31')
        ->and(app(PracticaService::class)->estado($practicante->fresh())->value)
        ->toBe(EstadoPeriodoPracticaEnum::EN_PERIODO->value);
});

it('la ampliacion queda registrada en activity_log', function () {
    $admin = crearUsuario([], 'admin');
    $practicante = crearPracticante([
        'fecha_inicio' => '2026-11-02',
        'fecha_fin' => '2026-11-30',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.users.ampliar-periodo', $practicante), [
            'fecha_fin' => '2026-12-20',
            'motivo' => 'Revisión administrativa del periodo.',
        ])
        ->assertRedirect(route('admin.dashboard'));

    $registro = Activity::query()->where('event', 'periodo_ampliado')->firstOrFail();

    expect($registro->subject_id)->toBe($practicante->id)
        ->and($registro->causer_id)->toBe($admin->id)
        ->and($registro->properties['datos_anteriores']['fecha_fin'])->toBe('2026-11-30')
        ->and($registro->properties['datos_nuevos']['fecha_fin'])->toBe('2026-12-20')
        ->and($registro->properties['datos_nuevos']['motivo'])->toBe('Revisión administrativa del periodo.')
        ->and($registro->properties['datos_nuevos']['administrador_id'])->toBe($admin->id)
        ->and($registro->properties['datos_nuevos']['estado_periodo_anterior'] ?? $registro->properties['datos_anteriores']['estado_periodo'])
        ->not->toBeNull();
});

it('un practicante con horas completadas no necesita ampliar su periodo', function () {
    $usuario = crearPracticante([
        'fecha_inicio' => '2026-01-05',
        'fecha_fin' => '2026-11-30',
    ]);

    crearJornadasRegistradas($usuario, 72);

    $seguimiento = seguimientoDe($usuario);

    expect($seguimiento['estado_periodo'])->toBe(EstadoPeriodoPracticaEnum::HORAS_COMPLETADAS->value)
        ->and($seguimiento['necesita_ampliacion'])->toBeFalse()
        ->and($seguimiento['dias_ampliacion_recomendados'])->toBe(0);

    $this->actingAs($usuario)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Has completado el total de horas requeridas', false);
});

it('un usuario administrador no queda bloqueado por las reglas de periodo', function () {
    $admin = crearUsuario([
        'fecha_inicio' => '2020-01-01',
        'fecha_fin' => '2020-12-31',
    ], 'admin');

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk();

    expect(app(PracticaService::class)->estado($admin)->value)
        ->toBe(EstadoPeriodoPracticaEnum::EN_PERIODO->value)
        ->and(app(PracticaService::class)->puedeAcceder($admin))->toBeTrue();
});
