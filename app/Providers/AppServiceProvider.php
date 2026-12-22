<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Customers\Contracts\VatNumberValidator;
use App\Domain\Documents\Contracts\DocumentStorage;
use App\Domain\Documents\Contracts\PdfRenderer;
use App\Domain\Documents\CreditNote;
use App\Domain\Documents\Document;
use App\Domain\Documents\DocumentLine;
use App\Domain\Documents\DocumentTax;
use App\Domain\Documents\Enums\DocumentType;
use App\Domain\Documents\Invoice;
use App\Domain\Documents\Quote;
use App\Domain\Issuer\Contracts\OutgoingMail;
use App\Domain\Shared\Contracts\Clock;
use App\Domain\Tax\SpanishTaxCalculator;
use App\Domain\Tax\TaxCalculator;
use App\Http\RateLimits;
use App\Infrastructure\Mail\ConfiguredMailer;
use App\Infrastructure\Pdf\BrowsershotRenderer;
use App\Infrastructure\Pdf\FakePdfRenderer;
use App\Infrastructure\Storage\FlysystemDocumentStorage;
use App\Infrastructure\Time\SystemClock;
use App\Infrastructure\Vies\FakeVatNumberValidator;
use App\Infrastructure\Vies\ViesRestValidator;
use App\Observers\DocumentChildObserver;
use App\Observers\DocumentObserver;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Conecta los puertos del dominio con sus adaptadores.
 *
 * El dominio solo conoce interfaces; aquí se decide qué implementación usa cada
 * entorno (constitución, principio III).
 *
 * Los listeners de app/Listeners (p. ej. RecordDocumentEvent) no se registran
 * aquí: Laravel los descubre por el tipo de su método handle, y registrarlos
 * también a mano los ejecutaría dos veces.
 */
final class AppServiceProvider extends ServiceProvider
{
    /** Valor de `invoice.vies.driver` y `invoice.pdf.driver` que usa el adaptador de mentira. */
    private const string FAKE_DRIVER = 'fake';

    /** @var array<class-string, class-string> */
    public array $singletons = [
        Clock::class => SystemClock::class,
        DocumentStorage::class => FlysystemDocumentStorage::class,
        OutgoingMail::class => ConfiguredMailer::class,
        TaxCalculator::class => SpanishTaxCalculator::class,
    ];

    public function register(): void
    {
        $this->app->singleton(PdfRenderer::class, static fn (): PdfRenderer => match (config('invoice.pdf.driver')) {
            self::FAKE_DRIVER => new FakePdfRenderer,
            default => new BrowsershotRenderer,
        });

        $this->app->singleton(VatNumberValidator::class, static fn (Application $app): VatNumberValidator => match (config('invoice.vies.driver')) {
            self::FAKE_DRIVER => FakeVatNumberValidator::valid(),
            default => new ViesRestValidator(
                $app->make(HttpClient::class),
                $app->make(Clock::class),
                (string) config('invoice.vies.endpoint'),
                (int) config('invoice.vies.timeout_seconds'),
            ),
        });
    }

    public function boot(): void
    {
        $this->registerImmutabilityObservers();
        $this->registerDocumentRouteBindings();
        RateLimits::register();
    }

    /**
     * `{type}` (invoices, credit-notes…) llega como DocumentType, y `{document}`
     * solo encuentra documentos de ese tipo: /credit-notes/{id-de-factura} da 404.
     *
     * Van aquí y no en routes/web.php para que sobrevivan a `route:cache`.
     */
    private function registerDocumentRouteBindings(): void
    {
        Route::bind('type', static fn (string $segment): DocumentType => DocumentType::tryFromRouteSegment($segment) ?? abort(404));

        Route::bind('document', static function (string $id, RoutingRoute $route): Document {
            $type = $route->parameter('type');
            $type = $type instanceof DocumentType ? $type : DocumentType::tryFromRouteSegment((string) $type);

            if ($type === null) {
                abort(404);
            }

            return Document::classFor($type)::query()->findOrFail($id);
        });
    }

    /**
     * Los eventos de Eloquent van por clase concreta: el observador se registra en
     * Document y en cada subclase para que ninguna quede sin proteger.
     */
    private function registerImmutabilityObservers(): void
    {
        foreach ([Document::class, Invoice::class, CreditNote::class, Quote::class] as $model) {
            $model::observe(DocumentObserver::class);
        }

        DocumentLine::observe(DocumentChildObserver::class);
        DocumentTax::observe(DocumentChildObserver::class);
    }
}
