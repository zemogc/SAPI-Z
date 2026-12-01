<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Todos los formularios esperan campos escalares: si un POST manda email[]=x, la validación
 * redirige con ese arreglo en el old input y la vista, al hacer value="{{ old('email') }}",
 * daba 500. Se descarta el arreglo antes de guardar la sesión y el campo vuelve vacío con su
 * error de validación. Un campo que de verdad sea arreglo (checkboxes múltiples) se añade a
 * $arreglos.
 */
class DescartarOldInputNoEscalar
{
    /** @var list<string> */
    protected array $arreglos = [];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $session = $request->hasSession() ? $request->session() : null;
        $old = $session?->get('_old_input');

        if (is_array($old)) {
            $escalares = array_filter(
                $old,
                fn ($valor, $campo) => ! is_array($valor) || in_array($campo, $this->arreglos, true),
                ARRAY_FILTER_USE_BOTH,
            );

            // put y no flash: conserva el ciclo de vida del flash (no alarga su duración)
            if (count($escalares) !== count($old)) {
                $session->put('_old_input', $escalares);
            }
        }

        return $response;
    }
}
