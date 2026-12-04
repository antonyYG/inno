<?php

use App\Models\Asistencia;
use App\Models\Justificacion;
use App\Models\User;
use App\Notifications\EvidenciaAsistenciaNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| Escenarios del vencimiento de evidencias:
| - Una evidencia aprobada antes de las 15:00 impide la falta automática.
| - Sin evidencia aprobada, PENDIENTE/TARDANZA cambia a FALTA a las 15:00.
| - El rechazo no cambia el estado y permite reenviar antes del plazo.
| - El proceso es idempotente, respeta fines de semana y fechas futuras.
| - La aprobación posterior a las 15:00 se bloquea.
*/

beforeEach(function (): void {
    Storage::fake('public');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function crearAsistenciaVencimiento(
    User $practicante,
    string $tipo = 'pendiente',
    string $fecha = '2026-11-16'
): Asistencia {
    return Asistencia::create([
        'usuario_id' => $practicante->id,
        'fecha' => $fecha,
        'tipo' => $tipo,
        'hora_inicio' => '08:00:00',
        'hora_fin' => '13:00:00',
        'tiempo_trabajado' => '05:00:00',
    ]);
}

function crearEvidenciaVencimiento(Asistencia $asistencia, string $estado = 'pendiente'): Justificacion
{
    return $asistencia->justificaciones()->create([
        'fecha' => $asistencia->fecha,
        'archivo_path' => 'evidencias/prueba.pdf',
        'descripcion' => 'Evidencia de prueba',
        'tipo' => 'evidencia',
        'estado' => $estado,
    ]);
}

function subirEvidenciaVencimiento($test, User $practicante, Asistencia $asistencia, string $archivo = 'trabajo.png'): void
{
    $test->actingAs($practicante)
        ->post(route('admin.practicing.evidencias.store', $asistencia), [
            'archivo' => UploadedFile::fake()->image($archivo),
            'descripcion' => 'Actividad realizada',
        ]);
}

it('cambia a falta una asistencia pendiente sin evidencia a las 15:00', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 15, 0, 0, 'America/Lima'));

    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'pendiente');

    $this->artisan('asistencia:procesar-evidencias')->assertSuccessful();

    expect($asistencia->fresh()->tipo->value)->toBe('falto')
        ->and($practicante->fresh()->notifications()->count())->toBe(1);

    $auditoria = DB::table('activity_log')
        ->where('event', 'falta_por_vencimiento_evidencia')
        ->first();

    $propiedades = json_decode($auditoria->properties, true);

    expect($auditoria)->not->toBeNull()
        ->and($auditoria->causer_id)->toBeNull()
        ->and($propiedades['datos_anteriores']['estado'])->toBe('pendiente')
        ->and($propiedades['datos_nuevos']['estado'])->toBe('falto')
        ->and($propiedades['datos_nuevos']['motivo'])->toBe('vencimiento_evidencia')
        ->and($propiedades['datos_nuevos']['responsable'])->toBe('automático')
        ->and($propiedades['datos_nuevos']['fecha_limite'])->toBe('2026-11-16 15:00:00');
});

it('conserva la asistencia pendiente si la evidencia fue aprobada antes de las 15:00', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 12, 0, 0, 'America/Lima'));

    $admin = crearUsuario([], 'admin');
    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'pendiente');

    subirEvidenciaVencimiento($this, $practicante, $asistencia);

    $this->actingAs($admin)
        ->post(route('admin.asistencias.validar', $asistencia))
        ->assertOk();

    Carbon::setTestNow(Carbon::create(2026, 11, 16, 15, 0, 0, 'America/Lima'));

    $this->artisan('asistencia:procesar-evidencias')->assertSuccessful();

    expect($asistencia->fresh()->tipo->value)->toBe('pendiente')
        ->and($asistencia->fresh()->justificaciones()->where('tipo', 'evidencia')->first()->estado)->toBe('aprobada')
        ->and($practicante->fresh()->notifications()->count())->toBe(0)
        ->and(DB::table('activity_log')->where('event', 'falta_por_vencimiento_evidencia')->count())->toBe(0);
});

it('cambia una tardanza sin evidencia aprobada a falta', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 15, 0, 0, 'America/Lima'));

    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'tardanza');

    $this->artisan('asistencia:procesar-evidencias')->assertSuccessful();

    expect($asistencia->fresh()->tipo->value)->toBe('falto');
});

it('cambia a falta si la evidencia sigue pendiente a las 15:00', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 15, 0, 0, 'America/Lima'));

    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'pendiente');
    $evidencia = crearEvidenciaVencimiento($asistencia, 'pendiente');

    $this->artisan('asistencia:procesar-evidencias')->assertSuccessful();

    expect($asistencia->fresh()->tipo->value)->toBe('falto')
        ->and($evidencia->fresh()->estado)->toBe('pendiente');
});

it('no procesa fines de semana', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 14, 15, 0, 0, 'America/Lima'));

    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'pendiente', '2026-11-14');

    $this->artisan('asistencia:procesar-evidencias')->assertSuccessful();

    expect($asistencia->fresh()->tipo->value)->toBe('pendiente');
});

it('no procesa el día actual antes de las 15:00', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 14, 59, 0, 'America/Lima'));

    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'pendiente');

    $this->artisan('asistencia:procesar-evidencias')->assertSuccessful();

    expect($asistencia->fresh()->tipo->value)->toBe('pendiente')
        ->and($practicante->fresh()->notifications()->count())->toBe(0);
});

it('rechaza procesar una fecha futura', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 10, 0, 0, 'America/Lima'));

    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'pendiente', '2026-11-17');

    $this->artisan('asistencia:procesar-evidencias', ['--fecha' => '2026-11-17'])
        ->assertFailed();

    expect($asistencia->fresh()->tipo->value)->toBe('pendiente');
});

it('es idempotente y no duplica auditorías ni notificaciones', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 15, 0, 0, 'America/Lima'));

    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'pendiente');

    $this->artisan('asistencia:procesar-evidencias')->assertSuccessful();
    $this->artisan('asistencia:procesar-evidencias')->assertSuccessful();

    expect($asistencia->fresh()->tipo->value)->toBe('falto')
        ->and(DB::table('activity_log')->where('event', 'falta_por_vencimiento_evidencia')->count())->toBe(1)
        ->and($practicante->fresh()->notifications()->count())->toBe(1);
});

it('bloquea la aprobación de la evidencia después de las 15:00', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 15, 1, 0, 'America/Lima'));

    $admin = crearUsuario([], 'admin');
    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'tardanza');
    $evidencia = crearEvidenciaVencimiento($asistencia, 'pendiente');

    $this->actingAs($admin)
        ->post(route('admin.asistencias.validar', $asistencia))
        ->assertStatus(422);

    expect($asistencia->fresh()->tipo->value)->toBe('tardanza')
        ->and($evidencia->fresh()->estado)->toBe('pendiente')
        ->and(DB::table('activity_log')->where('event', 'evidencia_validada')->count())->toBe(0);
});

it('permite confirmar una falta después de las 15:00 sin aprobar evidencias', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 16, 0, 0, 'America/Lima'));

    $admin = crearUsuario([], 'admin');
    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'falto');
    $evidencia = crearEvidenciaVencimiento($asistencia, 'pendiente');

    $this->actingAs($admin)
        ->post(route('admin.asistencias.validar', $asistencia))
        ->assertOk();

    expect($asistencia->fresh()->tipo->value)->toBe('falto')
        ->and($evidencia->fresh()->estado)->toBe('pendiente');
});

it('notifica al practicante al rechazar la evidencia sin cambiar el estado', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 12, 0, 0, 'America/Lima'));

    $admin = crearUsuario([], 'admin');
    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'tardanza');

    subirEvidenciaVencimiento($this, $practicante, $asistencia);

    $this->actingAs($admin)
        ->post(route('admin.asistencias.rechazar', $asistencia), ['observacion' => 'No corresponde'])
        ->assertOk();

    $notificacion = $practicante->fresh()->notifications()->first();

    expect($asistencia->fresh()->tipo->value)->toBe('tardanza')
        ->and($asistencia->fresh()->justificaciones()->first()->estado)->toBe('rechazada')
        ->and($notificacion->type)->toBe(EvidenciaAsistenciaNotification::class)
        ->and($notificacion->data['tipo'])->toBe('evidencia')
        ->and($notificacion->data['estado'])->toBe('rechazada')
        ->and($notificacion->data['observacion'])->toBe('No corresponde');
});

it('permite reenviar tras el rechazo y la aprobación evita la falta automática', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 12, 0, 0, 'America/Lima'));

    $admin = crearUsuario([], 'admin');
    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'tardanza');

    subirEvidenciaVencimiento($this, $practicante, $asistencia);
    $this->actingAs($admin)
        ->post(route('admin.asistencias.rechazar', $asistencia), ['observacion' => 'Corregir'])
        ->assertOk();

    subirEvidenciaVencimiento($this, $practicante, $asistencia, 'corregida.png');

    expect($asistencia->fresh()->justificaciones()->where('tipo', 'evidencia')->count())->toBe(2);

    $this->actingAs($admin)
        ->post(route('admin.asistencias.validar', $asistencia))
        ->assertOk();

    Carbon::setTestNow(Carbon::create(2026, 11, 16, 15, 0, 0, 'America/Lima'));

    $this->artisan('asistencia:procesar-evidencias')->assertSuccessful();

    expect($asistencia->fresh()->tipo->value)->toBe('tardanza')
        ->and($asistencia->fresh()->justificaciones()->where('tipo', 'evidencia')->where('estado', 'aprobada')->count())->toBe(1)
        ->and(DB::table('activity_log')->where('event', 'falta_por_vencimiento_evidencia')->count())->toBe(0);
});

it('procesa manualmente una fecha pasada con la opción fecha', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 16, 10, 0, 0, 'America/Lima'));

    $practicante = crearPracticante();
    $asistencia = crearAsistenciaVencimiento($practicante, 'pendiente', '2026-11-13');

    $this->artisan('asistencia:procesar-evidencias', ['--fecha' => '2026-11-13'])
        ->assertSuccessful();

    expect($asistencia->fresh()->tipo->value)->toBe('falto');
});

it('programa el proceso de evidencias de lunes a viernes a las 15:00 de Lima', function () {
    $evento = collect(app(Schedule::class)->events())
        ->first(fn ($evento): bool => str_contains((string) $evento->command, 'asistencia:procesar-evidencias'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('0 15 * * 1-5')
        ->and($evento->timezone)->toBe('America/Lima');
});
