<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Límites de las acciones que llaman a un servicio externo: el correo del
 * emisor y VIES. Evitan que un doble clic o un bucle agoten la cuenta de correo
 * o hagan que VIES bloquee al servidor.
 *
 * Son para toda la aplicación y no por visitante: solo hay un emisor.
 */
final class RateLimits
{
    public const string EMAIL = 'email';

    public const string VIES = 'vies';

    /** Peticiones por minuto de cada límite. */
    public const int EMAIL_PER_MINUTE = 10;

    public const int VIES_PER_MINUTE = 10;

    public static function register(): void
    {
        self::define(self::EMAIL, self::EMAIL_PER_MINUTE, 'Has enviado muchos emails seguidos. Espera un minuto y vuelve a intentarlo.');
        self::define(self::VIES, self::VIES_PER_MINUTE, 'Has hecho muchas comprobaciones seguidas en VIES. Espera un minuto y vuelve a intentarlo.');
    }

    private static function define(string $name, int $perMinute, string $message): void
    {
        RateLimiter::for($name, static fn (): Limit => Limit::perMinute($perMinute)
            ->response(static fn (Request $request, array $headers): Response => self::tooMany($request, $headers, $message)));
    }

    /** Vuelve a la página con el aviso; a una petición JSON se le contesta 429. */
    private static function tooMany(Request $request, array $headers, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], Response::HTTP_TOO_MANY_REQUESTS, $headers);
        }

        Inertia::flash('error', $message);

        return back();
    }
}
