<?php

namespace App\Http\Middleware;

use App\Enum\EstadoPeriodoPracticaEnum;
use App\Models\User;
use App\Services\PracticaService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class InactiveMiddleware
{
    public function __construct(
        protected PracticaService $practicaService
    ) {}

    /**
     * Controla cuentas inactivas y el acceso según el periodo de prácticas.
     * Los estados PENDIENTE_REVISION y HORAS_COMPLETADAS conservan el acceso
     * para que el practicante pueda consultar su información.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = Auth::user();

        if (! $usuario instanceof User) {
            return $next($request);
        }

        if (! $usuario->estado) {
            return $this->salir($request, 'Cuenta inactiva');
        }

        if ($usuario->hasRole('admin')) {
            return $next($request);
        }

        $estado = $this->practicaService->estado($usuario);

        if ($estado === EstadoPeriodoPracticaEnum::FUERA_DE_PERIODO) {
            return $this->salir(
                $request,
                'Tu periodo de prácticas todavía no ha iniciado.'
            );
        }

        return $next($request);
    }

    private function salir(Request $request, string $mensaje): Response
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => $mensaje,
        ])->onlyInput('email');
    }
}
