<?php

namespace App\Services;

use App\Exceptions\DniLookupException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class DniLookupService
{
    /**
     * Consulta los datos registrales de un DNI peruano en API Perú.
     *
     * @return array{dni: string, nombres: string, apellido_paterno: string, apellido_materno: string, apellidos: string}
     *
     * @throws DniLookupException
     */
    public function consultar(string $dni): array
    {
        $dni = trim($dni);

        if (! preg_match('/^\d{8}$/', $dni)) {
            throw new DniLookupException('El DNI debe tener exactamente 8 dígitos.', 422, 'invalid_input');
        }

        $token = config('services.apiperu.token');

        if (! $token) {
            throw new DniLookupException('La consulta de DNI no está configurada. Contacta al administrador.', 503, 'not_configured');
        }

        try {
            $response = Http::acceptJson()
                ->withToken((string) $token)
                ->timeout((int) config('services.apiperu.timeout', 5))
                ->post(rtrim((string) config('services.apiperu.base_url', 'https://api.apiperu.dev'), '/').'/dni', [
                    'dni' => $dni,
                ]);
        } catch (ConnectionException $exception) {
            $mensaje = str_contains(strtolower($exception->getMessage()), 'timed out')
                ? 'La consulta de DNI tardó demasiado. Intenta nuevamente.'
                : 'No se pudo conectar con el proveedor de DNI. Intenta nuevamente en unos segundos.';

            throw new DniLookupException($mensaje, 503, 'connection_error', $exception);
        }

        if ($response->json('code') === 'document_not_found' || $response->status() === 404) {
            throw new DniLookupException('No se encontró información para el DNI ingresado.', 404, 'document_not_found');
        }

        if ($response->json('code') === 'quota_exceeded' || $response->status() === 429) {
            throw new DniLookupException('Se alcanzó el límite de consultas de la API. Intenta nuevamente más tarde.', 429, 'quota_exceeded');
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new DniLookupException('No se pudo autenticar con el proveedor de DNI. Contacta al administrador.', 502, 'invalid_credentials');
        }

        if ($response->json('code') === 'upstream_unavailable' || $response->status() === 503) {
            throw new DniLookupException('El servicio de consulta de DNI no está disponible. Intenta nuevamente en unos segundos.', 503, 'upstream_unavailable');
        }

        if (! $response->successful() || $response->json('success') !== true) {
            $this->throwProviderError($response);
        }

        $data = $response->json('data');

        if (! is_array($data)) {
            throw new DniLookupException('El proveedor de DNI no devolvió información válida.', 502, 'invalid_response');
        }

        $nombres = trim((string) ($data['nombres'] ?? ''));
        $apellidoPaterno = trim((string) ($data['apellido_paterno'] ?? ''));
        $apellidoMaterno = trim((string) ($data['apellido_materno'] ?? ''));

        if ($nombres === '' || $apellidoPaterno === '' || $apellidoMaterno === '') {
            throw new DniLookupException('El proveedor de DNI no devolvió nombres y apellidos completos.', 502, 'incomplete_response');
        }

        return [
            'dni' => (string) ($data['numero'] ?? $dni),
            'nombres' => $nombres,
            'apellido_paterno' => $apellidoPaterno,
            'apellido_materno' => $apellidoMaterno,
            'apellidos' => trim($apellidoPaterno.' '.$apellidoMaterno),
        ];
    }

    /**
     * @return never
     */
    private function throwProviderError(Response $response): void
    {
        $code = (string) ($response->json('code') ?? 'provider_error');

        $message = $code === 'invalid_input'
            ? 'El DNI enviado no es válido.'
            : 'No se pudo consultar el DNI. Intenta nuevamente en unos segundos.';

        throw new DniLookupException($message, 502, $code);
    }
}
