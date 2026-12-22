<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;

it('las páginas de error están en español', function (int $status, string $message) {
    config(['app.debug' => false]);
    Route::get('/error-de-prueba', static fn () => abort($status));

    $this->get('/error-de-prueba')->assertStatus($status)->assertSee($message)->assertSee('lang="es"', escape: false);
})->with([
    [403, 'Acceso denegado'],
    [404, 'Página no encontrada'],
    [419, 'La página ha caducado'],
    [429, 'Demasiadas peticiones'],
    [500, 'Algo ha fallado'],
    [503, 'En mantenimiento'],
]);

it('todos los mensajes de validación de Laravel tienen traducción', function () {
    $keys = static fn (string $file): array => array_keys(Arr::dot(require $file));
    $english = $keys(base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'));

    $missing = array_filter(
        array_diff($english, $keys(lang_path('es/validation.php'))),
        // Ejemplos vacíos de la plantilla, no mensajes.
        static fn (string $key): bool => ! str_starts_with($key, 'custom.') && $key !== 'attributes',
    );

    expect(array_values($missing))->toBe([]);
});
