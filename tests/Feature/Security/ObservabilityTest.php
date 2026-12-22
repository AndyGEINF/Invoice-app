<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Sentry\State\HubInterface;

it('Sentry está apagado mientras no haya DSN', function (?string $dsn) {
    config(['sentry.dsn' => $dsn]);
    app()->forgetInstance(HubInterface::class);

    expect(app(HubInterface::class)->getClient()?->getOptions()->getDsn())->toBeNull();
})->with(['sin definir' => null, 'vacío' => '']);

it('con DSN se enciende sin enviar datos personales ni formularios', function () {
    config(['sentry.dsn' => 'https://clave@sentry.ejemplo.test/1']);
    app()->forgetInstance(HubInterface::class);

    $options = app(HubInterface::class)->getClient()?->getOptions();

    expect($options?->getDsn())->not->toBeNull()
        ->and($options?->shouldSendDefaultPii())->toBeFalse()
        ->and($options?->getMaxRequestBodySize())->toBe('never');
});

it('el canal json escribe una línea JSON por entrada, con su contexto', function () {
    $path = tempnam(sys_get_temp_dir(), 'log');
    config(['logging.channels.json.driver' => 'single', 'logging.channels.json.path' => $path]);

    Log::channel('json')->info('Factura {number} emitida', ['number' => 'F2026-0001']);
    Log::channel('json')->error('Fallo', ['exception' => new RuntimeException('sin conexión')]);

    $entries = array_map(
        static fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
        file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
    );
    Log::forgetChannel('json');
    @unlink($path);

    expect($entries)->toHaveCount(2)
        ->and($entries[0]['message'])->toBe('Factura F2026-0001 emitida')
        ->and($entries[0]['context']['number'])->toBe('F2026-0001')
        ->and($entries[1]['context']['exception']['message'])->toBe('sin conexión')
        ->and($entries[1]['context']['exception'])->toHaveKey('trace');
});
