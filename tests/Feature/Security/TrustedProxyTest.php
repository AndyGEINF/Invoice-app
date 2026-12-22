<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/url-de-prueba', static fn () => response()->json(['url' => url('/build/app.css'), 'ip' => request()->ip()]));
});

/** Petición que llega desde `$proxy` diciendo que el visitante usa HTTPS. */
function forwardedRequest(string $proxy): array
{
    return test()->withServerVariables(['REMOTE_ADDR' => $proxy, 'HTTP_HOST' => 'facturas.ejemplo.es'])
        ->getJson('http://facturas.ejemplo.es/url-de-prueba', [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '203.0.113.7',
            'X-Forwarded-Host' => 'otro-dominio.ejemplo',
        ])
        ->json();
}

it('detrás de un proxy local o de la red privada usa HTTPS, sin fiarse del dominio que diga', function (string $proxy) {
    expect(forwardedRequest($proxy))->toBe(['url' => 'https://facturas.ejemplo.es/build/app.css', 'ip' => '203.0.113.7']);
})->with(['misma máquina' => '127.0.0.1', 'red de Docker' => '172.18.0.1', 'red local' => '192.168.1.10']);

it('no hace caso de esas cabeceras si vienen de Internet', function () {
    expect(forwardedRequest('198.51.100.20'))->toBe(['url' => 'http://facturas.ejemplo.es/build/app.css', 'ip' => '198.51.100.20']);
});
