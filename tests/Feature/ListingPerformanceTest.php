<?php

declare(strict_types=1);

use App\Domain\Customers\Customer;
use App\Domain\Documents\Invoice;
use App\Domain\Documents\Quote;
use Illuminate\Support\Facades\DB;

/** Consultas que hace una petición. */
function queriesOf(string $url): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    inertiaGet($url)->assertOk();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

it('un listado con más filas no hace más consultas', function (string $url, Closure $seed) {
    configuredIssuer();
    $seed(10);
    $few = queriesOf("{$url}?per_page=50");

    $seed(40);

    expect(queriesOf("{$url}?per_page=50"))->toBe($few);
})->with([
    'facturas' => ['/invoices', fn (int $count) => Invoice::factory()->count($count)->issued()->for(Customer::factory())->create()],
    'presupuestos' => ['/quotes', fn (int $count) => Quote::factory()->count($count)->for(Customer::factory())->create()],
    'clientes' => ['/customers', fn (int $count) => Customer::factory()->count($count)->create()],
]);
