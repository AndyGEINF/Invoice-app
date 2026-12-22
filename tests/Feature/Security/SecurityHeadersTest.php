<?php

declare(strict_types=1);

use App\Domain\Documents\Contracts\DocumentStorage;
use App\Domain\Documents\Invoice;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;

/** Valor de una directiva de la CSP: `script-src` → "'self' 'nonce-…'". */
function cspDirective(string $policy, string $name): ?string
{
    return preg_match("/(?:^|; ){$name} ([^;]+)/", $policy, $match) === 1 ? $match[1] : null;
}

it('todas las páginas llevan las cabeceras de seguridad, también un 404', function (string $url, int $status) {
    $this->get($url)
        ->assertStatus($status)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy')
        ->assertHeader('Content-Security-Policy');
})->with(['panel' => ['/dashboard', 200], 'no existe' => ['/no-existe', 404]]);

it('solo deja ejecutar scripts propios: cada script en línea lleva el valor de la política', function () {
    $response = $this->get('/dashboard')->assertOk();
    $scripts = cspDirective((string) $response->headers->get('Content-Security-Policy'), 'script-src');

    expect($scripts)->not->toContain('unsafe-inline')->not->toContain('unsafe-eval')
        ->and(preg_match("/'nonce-([^']+)'/", (string) $scripts, $nonce))->toBe(1);

    preg_match_all('/<script\b(?![^>]*\bsrc=)(?![^>]*application\/json)[^>]*>/', (string) $response->getContent(), $inline);
    expect($inline[0])->not->toBeEmpty()->each->toContain("nonce=\"{$nonce[1]}\"");
});

it('el valor cambia en cada petición', function () {
    $policies = array_map(fn () => $this->get('/dashboard')->headers->get('Content-Security-Policy'), range(1, 2));

    expect($policies[0])->not->toBe($policies[1]);
});

it('un PDF no lleva política de contenido, para no romper el visor del navegador', function () {
    configuredIssuer();
    $invoice = Invoice::factory()->issued()->create(['pdf_path' => 'factura.pdf']);
    Storage::disk(config('invoice.storage.documents_disk'))->put('factura.pdf', '%PDF-1.7');

    expect(app(DocumentStorage::class)->get('factura.pdf'))->toBe('%PDF-1.7');
    $this->get("/invoices/{$invoice->id}/pdf")
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeaderMissing('Content-Security-Policy');
});

it('al desarrollar no estorba al servidor de Vite ni a la página de error', function () {
    Route::get('/falla', static fn () => throw new RuntimeException('fallo de prueba'));

    config(['app.debug' => true]);
    $this->get('/falla')->assertServerError()->assertHeaderMissing('Content-Security-Policy');
    config(['app.debug' => false]);
    $this->get('/falla')->assertServerError()->assertHeader('Content-Security-Policy');

    $hotFile = tempnam(sys_get_temp_dir(), 'hot');
    file_put_contents($hotFile, 'http://127.0.0.1:5173');
    Vite::useHotFile($hotFile);
    $this->get('/dashboard')->assertHeaderMissing('Content-Security-Policy');
    unlink($hotFile);
});
