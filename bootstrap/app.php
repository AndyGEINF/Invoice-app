<?php

use App\Http\DomainErrors;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Detrás de un proxy con HTTPS (docs/deploy.md) la aplicación recibe HTTP: sin
        // esto pediría sus estilos por http:// y el navegador los bloquearía. Solo se
        // cree a proxies de la propia máquina o de la red privada, y nunca el dominio.
        $middleware->trustProxies(
            at: 'private_ranges',
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT,
        );

        // Global: también en los errores, que se pintan fuera del grupo web.
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Reglas de negocio (emisor incompleto, factura inmutable, fechas…) → 422
        // con errors.domain; nunca un 500 (contracts/web-routes.md).
        $exceptions->map(DomainException::class, DomainErrors::toValidation(...));

        // Sin SENTRY_LARAVEL_DSN no envía nada (config/sentry.php).
        Integration::handles($exceptions);
    })->create();
