<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Laravel responde 419 (sesión vencida) y 429 (límite del asistente) con su texto en inglés,
        // y el asistente muestra ese "message" tal cual al usuario.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            $espera = (int) ($e->getHeaders()['Retry-After'] ?? 0);
            $mensaje = match ($e->getStatusCode()) {
                419 => 'Tu sesión expiró. Recarga la página e intenta de nuevo.',
                429 => 'Hiciste demasiadas solicitudes seguidas. '
                    .($espera > 0 ? "Espera {$espera} segundos e intenta de nuevo." : 'Espera un momento e intenta de nuevo.'),
                default => null,
            };

            return $mensaje ? response()->json(['message' => $mensaje], $e->getStatusCode(), $e->getHeaders()) : null;
        });
    })->create();
