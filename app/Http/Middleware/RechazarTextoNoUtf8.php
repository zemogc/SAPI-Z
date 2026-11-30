<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rechaza con error de validación el texto que no es UTF-8 válido. Antes se guardaba tal cual y
 * un solo registro así (una ciudad, unas notas) dejaba vacío el JSON de las gráficas del panel y
 * hacía fallar con 500 cada pregunta al asistente de IA, para todos los usuarios. Las contraseñas
 * se excluyen: solo se guarda su hash.
 */
class RechazarTextoNoUtf8
{
    /** @var list<string> */
    protected array $except = ['current_password', 'password', 'password_confirmation'];

    public function handle(Request $request, Closure $next): Response
    {
        $errores = $this->revisar($request->except($this->except));

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        return $next($request);
    }

    /**
     * @return array<string, string>
     */
    private function revisar(array $datos, string $prefijo = ''): array
    {
        $errores = [];

        foreach ($datos as $campo => $valor) {
            // La clave también llega del cliente: sin limpiarla, la respuesta JSON del 422 fallaría
            $clave = $prefijo.mb_scrub((string) $campo, 'UTF-8');

            if (is_array($valor)) {
                $errores += $this->revisar($valor, $clave.'.');
            } elseif (is_string($valor) && ! mb_check_encoding($valor, 'UTF-8')) {
                $errores[$clave] = 'El texto tiene caracteres no válidos. Escríbelo de nuevo.';
            }
        }

        return $errores;
    }
}
