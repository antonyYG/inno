<?php

use App\Models\Area;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

function datosUsuarioConDni(string $dni, string $email = 'nuevo@practicontrol.test'): array
{
    return [
        'dni' => $dni,
        'nombre' => 'Juan Carlos',
        'apellidos' => 'Pérez García',
        'rol' => 'admin',
        'email' => $email,
        'password' => 'password123',
    ];
}

beforeEach(function (): void {
    config()->set('services.apiperu.token', 'token-de-prueba');
    config()->set('services.apiperu.base_url', 'https://api.apiperu.dev');
});

it('registra un usuario con un DNI válido de 8 dígitos', function () {
    $admin = crearUsuario([], 'admin');

    $this->actingAs($admin)
        ->post(route('admin.users.store'), datosUsuarioConDni('12345678'))
        ->assertRedirect(route('admin.users.index'));

    $this->assertDatabaseHas('usuarios', [
        'dni' => '12345678',
        'email' => 'nuevo@practicontrol.test',
    ]);
});

it('rechaza un DNI duplicado', function () {
    $admin = crearUsuario([], 'admin');
    crearUsuario(['dni' => '12345678'], 'practicante');

    $this->actingAs($admin)
        ->post(route('admin.users.store'), datosUsuarioConDni('12345678'))
        ->assertSessionHasErrors('dni');
});

it('rechaza DNI con menos o más de 8 dígitos', function (string $dni) {
    $admin = crearUsuario([], 'admin');

    $this->actingAs($admin)
        ->post(route('admin.users.store'), datosUsuarioConDni($dni))
        ->assertSessionHasErrors('dni');
})->with([
    'siete dígitos' => '1234567',
    'nueve dígitos' => '123456789',
]);

it('autocompleta nombres y apellidos desde API Perú', function () {
    $admin = crearUsuario([], 'admin');

    Http::fake([
        'api.apiperu.dev/dni' => Http::response([
            'success' => true,
            'code' => 'found',
            'data' => [
                'numero' => '44556677',
                'nombre_completo' => 'PEREZ GARCIA JUAN CARLOS',
                'nombres' => 'JUAN CARLOS',
                'apellido_paterno' => 'PEREZ',
                'apellido_materno' => 'GARCIA',
            ],
        ]),
    ]);

    $this->actingAs($admin)
        ->getJson(route('admin.users.dni.consultar', '44556677'))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.dni', '44556677')
        ->assertJsonPath('data.nombres', 'JUAN CARLOS')
        ->assertJsonPath('data.apellidos', 'PEREZ GARCIA');

    Http::assertSent(function (ClientRequest $request): bool {
        return $request->url() === 'https://api.apiperu.dev/dni'
            && $request->method() === 'POST'
            && $request['dni'] === '44556677'
            && $request->hasHeader('Authorization', 'Bearer token-de-prueba');
    });
});

it('informa cuando el DNI no existe', function () {
    $admin = crearUsuario([], 'admin');

    Http::fake([
        'api.apiperu.dev/dni' => Http::response([
            'success' => false,
            'code' => 'document_not_found',
            'message' => 'El DNI no existe',
        ], 404),
    ]);

    $this->actingAs($admin)
        ->getJson(route('admin.users.dni.consultar', '99999999'))
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'document_not_found')
        ->assertJsonPath('message', 'No se encontró información para el DNI ingresado.');
});

it('informa cuando la API no está disponible', function () {
    $admin = crearUsuario([], 'admin');

    Http::fake([
        'api.apiperu.dev/dni' => Http::response([
            'success' => false,
            'code' => 'upstream_unavailable',
            'message' => 'Servicio no disponible',
        ], 503),
    ]);

    $this->actingAs($admin)
        ->getJson(route('admin.users.dni.consultar', '44556677'))
        ->assertStatus(503)
        ->assertJsonPath('code', 'upstream_unavailable')
        ->assertJsonPath('message', 'El servicio de consulta de DNI no está disponible. Intenta nuevamente en unos segundos.');
});

it('informa cuando se alcanza el límite de consultas', function () {
    $admin = crearUsuario([], 'admin');

    Http::fake([
        'api.apiperu.dev/dni' => Http::response([
            'success' => false,
            'code' => 'quota_exceeded',
            'message' => 'Cuota excedida',
        ], 429),
    ]);

    $this->actingAs($admin)
        ->getJson(route('admin.users.dni.consultar', '44556677'))
        ->assertStatus(429)
        ->assertJsonPath('code', 'quota_exceeded')
        ->assertJsonPath('message', 'Se alcanzó el límite de consultas de la API. Intenta nuevamente más tarde.');
});

it('informa cuando la API no está configurada', function () {
    config()->set('services.apiperu.token', null);

    $admin = crearUsuario([], 'admin');

    $this->actingAs($admin)
        ->getJson(route('admin.users.dni.consultar', '44556677'))
        ->assertStatus(503)
        ->assertJsonPath('code', 'not_configured')
        ->assertJsonPath('message', 'La consulta de DNI no está configurada. Contacta al administrador.');

    Http::assertNothingSent();
});

it('actualiza el DNI al editar un usuario existente', function () {
    $admin = crearUsuario([], 'admin');
    $usuario = crearUsuario(['dni' => '11111111'], 'practicante');

    $this->actingAs($admin)
        ->put(route('admin.users.update', $usuario), array_merge(datosUsuarioConDni('22222222', $usuario->email), [
            'rol' => 'practicante',
            'discord_id' => '123456789012345678',
            'area_id' => Area::factory()->create()->id,
        ]))
        ->assertRedirect(route('admin.users.index'));

    expect($usuario->fresh()->dni)->toBe('22222222');
});

it('conserva el DNI existente cuando la edición no lo envía', function () {
    $admin = crearUsuario([], 'admin');
    $usuario = crearUsuario(['dni' => '33333333'], 'practicante');

    $this->actingAs($admin)
        ->put(route('admin.users.update', $usuario), [
            'nombre' => 'Nombre actualizado',
            'apellidos' => 'Apellido actualizado',
            'rol' => 'admin',
            'email' => $usuario->email,
        ])
        ->assertRedirect(route('admin.users.index'));

    expect($usuario->fresh()->dni)->toBe('33333333')
        ->and($usuario->fresh()->nombre)->toBe('Nombre actualizado');
});

it('la migración conserva usuarios anteriores y les asigna un DNI transitorio', function () {
    Schema::table('usuarios', function ($table): void {
        $table->dropUnique(['dni']);
        $table->dropColumn('dni');
    });

    $id = DB::table('usuarios')->insertGetId([
        'nombre' => 'Usuario',
        'apellidos' => 'Anterior',
        'email' => 'anterior@practicontrol.test',
        'password' => bcrypt('password123'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $migracion = require database_path('migrations/2026_11_23_000000_add_dni_to_usuarios_table.php');
    $migracion->up();

    $usuario = DB::table('usuarios')->where('id', $id)->first();

    expect($usuario->nombre)->toBe('Usuario')
        ->and($usuario->email)->toBe('anterior@practicontrol.test')
        ->and($usuario->dni)->toBe(sprintf('%08d', 90000000 + $id));
});
