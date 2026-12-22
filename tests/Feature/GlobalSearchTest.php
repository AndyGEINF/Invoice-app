<?php

declare(strict_types=1);

use App\Domain\Customers\Customer;
use App\Domain\Documents\CreditNote;
use App\Domain\Documents\Invoice;
use App\Domain\Documents\Quote;
use App\Http\Queries\GlobalSearchQuery;
use Carbon\CarbonImmutable;

/** @return list<array<string, string|null>> */
function globalSearch(string $text): array
{
    return test()->getJson('/search?q='.rawurlencode($text))->assertOk()->json();
}

it('encuentra facturas, rectificativas, presupuestos y clientes por el nombre del cliente', function () {
    $customer = Customer::factory()->create(['legal_name' => 'Ferretería Robles SL']);
    $invoice = Invoice::factory()->issued()->for($customer)->create();
    $creditNote = CreditNote::factory()->draft()->for($customer)->create();
    $quote = Quote::factory()->for($customer)->create();
    Invoice::factory()->issued()->for(Customer::factory()->create(['legal_name' => 'Otra Empresa SL']))->create();

    $results = collect(globalSearch('robles'));

    expect($results->pluck('id', 'kind')->all())->toEqualCanonicalizing([
        'customer' => $customer->id,
        'invoice' => $invoice->id,
        'credit_note' => $creditNote->id,
        'quote' => $quote->id,
    ])->and($results)->toHaveCount(4);
});

it('cada resultado trae lo que se muestra y la URL de su ficha', function () {
    $customer = Customer::factory()->create(['legal_name' => 'Ferretería Robles SL', 'tax_id' => 'B12345674']);
    $invoice = Invoice::factory()->issued(CarbonImmutable::parse('2026-10-01'))->for($customer)->create();

    expect(globalSearch((string) $invoice->full_number))->toBe([[
        'id' => $invoice->id,
        'kind' => 'invoice',
        'title' => $invoice->full_number,
        'subtitle' => $invoice->customer_snapshot['legal_name'],
        'amount' => $invoice->total->format(),
        'url' => "/invoices/{$invoice->id}",
    ]]);

    expect(collect(globalSearch('B12345674'))->firstWhere('kind', 'customer'))->toBe([
        'id' => $customer->id,
        'kind' => 'customer',
        'title' => 'Ferretería Robles SL',
        'subtitle' => 'B12345674',
        'amount' => null,
        'url' => "/customers/{$customer->id}",
    ]);
});

it('un borrador, que no tiene número, se identifica como borrador', function () {
    $customer = Customer::factory()->create(['legal_name' => 'Talleres Vega SL']);
    Invoice::factory()->draft()->for($customer)->create();

    expect(collect(globalSearch('vega'))->firstWhere('kind', 'invoice'))->toMatchArray([
        'title' => 'Borrador',
        'subtitle' => 'Talleres Vega SL',
    ]);
});

it('devuelve como mucho 20 resultados y deja sitio a los documentos', function () {
    $customers = Customer::factory()->count(8)->sequence(fn ($sequence) => ['legal_name' => "Reforma {$sequence->index} SL"])->create();
    Invoice::factory()->count(30)->draft()->for($customers->first())->create();

    $kinds = collect(globalSearch('reforma'))->countBy('kind');

    expect($kinds->sum())->toBe(GlobalSearchQuery::MAX_RESULTS)
        ->and($kinds['customer'])->toBe(GlobalSearchQuery::MAX_CUSTOMERS)
        ->and($kinds['invoice'])->toBe(GlobalSearchQuery::MAX_RESULTS - GlobalSearchQuery::MAX_CUSTOMERS);
});

it('sin texto no devuelve nada', function (string $query) {
    Customer::factory()->create();

    $this->getJson("/search{$query}")->assertOk()->assertExactJson([]);
})->with(['sin q' => '', 'q vacía' => '?q=', 'solo espacios' => '?q=%20%20', 'q como lista' => '?q[]=a']);

it('busca los comodines de LIKE de forma literal', function (string $wildcard) {
    Customer::factory()->create(['legal_name' => 'Sin comodines SL', 'trade_name' => null, 'email' => null]);
    $literal = Customer::factory()->create(['legal_name' => "Rebajas {$wildcard} SL", 'trade_name' => null, 'email' => null]);

    expect(array_column(globalSearch($wildcard), 'id'))->toBe([$literal->id]);
})->with(['porcentaje' => '%', 'guion bajo' => '_', 'barra invertida' => '\\']);

it('no ofrece clientes archivados, pero sí sus facturas', function () {
    $customer = Customer::factory()->archived()->create(['legal_name' => 'Cerrada SL']);
    $invoice = Invoice::factory()->draft()->for($customer)->create();

    expect(array_column(globalSearch('cerrada'), 'id'))->toBe([$invoice->id]);
});
