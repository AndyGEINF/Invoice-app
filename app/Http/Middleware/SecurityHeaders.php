<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad de todas las páginas.
 *
 * La política de contenido (CSP) solo deja ejecutar los scripts propios: si un
 * dato de un cliente llevara código, el navegador no lo ejecutaría.
 */
final class SecurityHeaders
{
    private const array HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        // Nadie puede meter la aplicación en un marco para engañar con los clics.
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), geolocation=(), microphone=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        // Antes de pintar la página: la plantilla y Vite ponen este valor en sus scripts.
        $nonce = Vite::useCspNonce();

        /** @var Response $response */
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }

        if ($this->shouldSendPolicy($response)) {
            $response->headers->set('Content-Security-Policy', self::policy($nonce));
        }

        return $response;
    }

    /**
     * Solo en páginas HTML: en un PDF puede romper el visor del navegador. Al
     * desarrollar tampoco va con el servidor de Vite (sirve desde otro puerto) ni
     * con la página de error de Laravel (usa scripts en línea).
     */
    private function shouldSendPolicy(Response $response): bool
    {
        $isHtml = str_starts_with((string) $response->headers->get('Content-Type'), 'text/html');
        $isDebugPage = config('app.debug') && $response->isServerError();

        return $isHtml && ! $isDebugPage && ! Vite::isRunningHot();
    }

    private static function policy(string $nonce): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            // Los componentes y la plantilla del documento usan estilos en línea.
            "style-src 'self' 'unsafe-inline'",
            // data: y blob: para el logotipo; https: por si se guarda en S3.
            "img-src 'self' data: blob: https:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
