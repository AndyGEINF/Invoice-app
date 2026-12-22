<?php

declare(strict_types=1);

use App\Domain\Customers\Customer;
use App\Domain\Documents\DocumentSend;
use App\Domain\Documents\Invoice;
use App\Http\RateLimits;
use App\Jobs\SendDocumentEmailJob;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    configuredIssuer();
    config(['mail.default' => 'smtp']);
    Queue::fake();
});

const RATE_LIMIT_EMAIL = ['to' => ['cliente@ejemplo.test'], 'subject' => 'Tu factura', 'body' => 'Hola'];

it('a partir del límite por minuto no se encolan más emails y se explica', function () {
    $invoice = Invoice::factory()->issued()->for(Customer::factory())->create();
    $url = "/invoices/{$invoice->id}/email";

    foreach (range(1, RateLimits::EMAIL_PER_MINUTE) as $attempt) {
        $this->post($url, RATE_LIMIT_EMAIL)->assertInertiaFlashMissing('error');
    }

    $this->from("/invoices/{$invoice->id}")->post($url, RATE_LIMIT_EMAIL)
        ->assertRedirect("/invoices/{$invoice->id}")
        ->assertInertiaFlash('error', 'Has enviado muchos emails seguidos. Espera un minuto y vuelve a intentarlo.');

    Queue::assertPushed(SendDocumentEmailJob::class, RateLimits::EMAIL_PER_MINUTE);
    expect(DocumentSend::query()->count())->toBe(RateLimits::EMAIL_PER_MINUTE);

    // Pasado el minuto se puede volver a enviar.
    $this->travel(61)->seconds();
    $this->post($url, RATE_LIMIT_EMAIL);
    Queue::assertPushed(SendDocumentEmailJob::class, RateLimits::EMAIL_PER_MINUTE + 1);
});

it('limita las comprobaciones en VIES sin gastar el límite de los emails', function () {
    $customer = Customer::factory()->intraCommunity()->create();

    foreach (range(1, RateLimits::VIES_PER_MINUTE) as $attempt) {
        $this->post("/customers/{$customer->id}/validate-vat")->assertRedirect("/customers/{$customer->id}")->assertInertiaFlashMissing('error');
    }

    $this->postJson("/customers/{$customer->id}/validate-vat")->assertTooManyRequests()->assertHeader('Retry-After');

    $invoice = Invoice::factory()->issued()->for($customer)->create();
    $this->postJson("/invoices/{$invoice->id}/email", RATE_LIMIT_EMAIL)->assertRedirect();
});
