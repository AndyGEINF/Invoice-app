<?php

use App\Domain\Documents\Enums\DocumentType;
use App\Http\Controllers\Customers\CustomerArchiveController;
use App\Http\Controllers\Customers\CustomerFormController;
use App\Http\Controllers\Customers\CustomerIndexController;
use App\Http\Controllers\Customers\CustomerNotesController;
use App\Http\Controllers\Customers\CustomerSearchController;
use App\Http\Controllers\Customers\CustomerShowController;
use App\Http\Controllers\Customers\ValidateVatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Documents\ConvertQuoteController;
use App\Http\Controllers\Documents\DocumentFormController;
use App\Http\Controllers\Documents\DocumentIndexController;
use App\Http\Controllers\Documents\DocumentPdfController;
use App\Http\Controllers\Documents\DocumentPreviewController;
use App\Http\Controllers\Documents\DocumentShowController;
use App\Http\Controllers\Documents\DuplicateDocumentController;
use App\Http\Controllers\Documents\InternalNotesController;
use App\Http\Controllers\Documents\IssueInvoiceController;
use App\Http\Controllers\Documents\PaidMarkerController;
use App\Http\Controllers\Documents\QuoteTransitionController;
use App\Http\Controllers\Documents\RectifyInvoiceController;
use App\Http\Controllers\Documents\SendDocumentController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\Issuer\IssuerSettingsController;
use App\Http\Controllers\Issuer\MailSettingsController;
use App\Http\Controllers\Products\ProductArchiveController;
use App\Http\Controllers\Products\ProductFormController;
use App\Http\Controllers\Products\ProductIndexController;
use App\Http\Controllers\Products\ProductSearchController;
use App\Http\Controllers\Series\SeriesController;
use App\Http\RateLimits;
use Illuminate\Support\Facades\Route;

// La aplicación no tiene login: ninguna ruta usa middleware de autenticación
// (constitución v2, principio V). El acceso se restringe en el despliegue.

Route::redirect('/', '/dashboard');

Route::get('/dashboard', DashboardController::class)->name('dashboard');

// Paleta Ctrl+K: facturas, rectificativas, presupuestos y clientes.
Route::get('/search', GlobalSearchController::class)->name('search');

// Datos del emisor. El formulario lleva el logotipo, así que se envía como
// multipart con POST + `_method=PUT` (Inertia lo hace solo).
Route::get('/settings/issuer', [IssuerSettingsController::class, 'edit'])->name('settings.issuer');
Route::put('/settings/issuer', [IssuerSettingsController::class, 'update'])->name('settings.issuer.update');

// Cuenta de correo desde la que se envían los documentos.
Route::get('/settings/mail', [MailSettingsController::class, 'edit'])->name('settings.mail');
Route::put('/settings/mail', [MailSettingsController::class, 'update'])->name('settings.mail.update');
Route::delete('/settings/mail', [MailSettingsController::class, 'destroy'])->name('settings.mail.destroy');

// Series de numeración. Con documentos no se borran: se desactivan (FR-032).
Route::get('/settings/series', [SeriesController::class, 'index'])->name('settings.series');
Route::post('/settings/series', [SeriesController::class, 'store'])->name('settings.series.store');
Route::prefix('/settings/series/{series}')->whereUuid('series')->group(function (): void {
    Route::put('/', [SeriesController::class, 'update'])->name('settings.series.update');
    Route::post('/toggle', [SeriesController::class, 'toggle'])->name('settings.series.toggle');
    Route::delete('/', [SeriesController::class, 'destroy'])->name('settings.series.destroy');
});

// Clientes y catálogo. No se borran: se archivan (las facturas los referencian).
Route::prefix('/customers')->name('customers.')->group(function (): void {
    Route::get('/', CustomerIndexController::class)->name('index');
    Route::get('/search', CustomerSearchController::class)->name('search');
    Route::get('/create', [CustomerFormController::class, 'create'])->name('create');
    Route::post('/', [CustomerFormController::class, 'store'])->name('store');

    Route::prefix('/{customer}')->whereUuid('customer')->group(function (): void {
        Route::get('/', CustomerShowController::class)->name('show');
        Route::get('/edit', [CustomerFormController::class, 'edit'])->name('edit');
        Route::put('/', [CustomerFormController::class, 'update'])->name('update');
        Route::post('/archive', [CustomerArchiveController::class, 'archive'])->name('archive');
        Route::post('/restore', [CustomerArchiveController::class, 'restore'])->name('restore');
        Route::post('/validate-vat', ValidateVatController::class)->middleware('throttle:'.RateLimits::VIES)->name('validate-vat');
        Route::patch('/notes', CustomerNotesController::class)->name('notes');
    });
});

Route::prefix('/products')->name('products.')->group(function (): void {
    Route::get('/', ProductIndexController::class)->name('index');
    Route::get('/search', ProductSearchController::class)->name('search');
    Route::get('/create', [ProductFormController::class, 'create'])->name('create');
    Route::post('/', [ProductFormController::class, 'store'])->name('store');

    Route::prefix('/{product}')->whereUuid('product')->group(function (): void {
        Route::get('/edit', [ProductFormController::class, 'edit'])->name('edit');
        Route::put('/', [ProductFormController::class, 'update'])->name('update');
        Route::post('/archive', [ProductArchiveController::class, 'archive'])->name('archive');
        Route::post('/restore', [ProductArchiveController::class, 'restore'])->name('restore');
    });
});

/*
| Documentos: un único recurso con el tipo en la URL (/quotes, /invoices,
| /credit-notes). `{type}` llega al controlador como DocumentType y `{document}`
| solo encuentra documentos de ese tipo (bindings en AppServiceProvider).
*/

$allTypes = array_map(static fn (DocumentType $type): string => $type->routeSegment(), DocumentType::cases());
$quotes = [DocumentType::Quote->routeSegment()];
$fiscalTypes = [DocumentType::Invoice->routeSegment(), DocumentType::CreditNote->routeSegment()];

// Las rectificativas no se crean desde cero ni se duplican: nacen de la factura que corrigen.
$creatableTypes = [DocumentType::Quote->routeSegment(), DocumentType::Invoice->routeSegment()];

Route::name('documents.')->group(function () use ($allTypes, $quotes, $fiscalTypes, $creatableTypes): void {
    Route::get('/{type}', DocumentIndexController::class)->whereIn('type', $allTypes)->name('index');
    Route::get('/{type}/create', [DocumentFormController::class, 'create'])->whereIn('type', $creatableTypes)->name('create');
    Route::post('/{type}', [DocumentFormController::class, 'store'])->whereIn('type', $creatableTypes)->name('store');

    Route::prefix('/{type}/{document}')
        ->whereUuid('document')
        ->group(function () use ($allTypes, $quotes, $fiscalTypes, $creatableTypes): void {
            Route::whereIn('type', $allTypes)->group(function (): void {
                Route::get('/', DocumentShowController::class)->name('show');
                Route::get('/edit', [DocumentFormController::class, 'edit'])->name('edit');
                Route::get('/preview', DocumentPreviewController::class)->name('preview');
                Route::get('/pdf', DocumentPdfController::class)->name('pdf');
                Route::post('/email', SendDocumentController::class)->middleware('throttle:'.RateLimits::EMAIL)->name('email');
                Route::put('/', [DocumentFormController::class, 'update'])->name('update');
                Route::delete('/', [DocumentFormController::class, 'destroy'])->name('destroy');
                Route::patch('/internal-notes', InternalNotesController::class)->name('internal-notes');
            });

            Route::post('/issue', IssueInvoiceController::class)->whereIn('type', $fiscalTypes)->name('issue');

            // Marcador visual de cobro (sin importes ni formas de pago).
            Route::post('/paid', [PaidMarkerController::class, 'store'])->whereIn('type', $fiscalTypes)->name('paid.store');
            Route::delete('/paid', [PaidMarkerController::class, 'destroy'])->whereIn('type', $fiscalTypes)->name('paid.destroy');
            Route::post('/duplicate', DuplicateDocumentController::class)->whereIn('type', $creatableTypes)->name('duplicate');

            // Corregir una factura emitida: nace una rectificativa en borrador.
            Route::post('/rectify', RectifyInvoiceController::class)->whereIn('type', [DocumentType::Invoice->routeSegment()])->name('rectify');

            // Ciclo del presupuesto: enviar, aceptar, rechazar y convertir en factura.
            Route::post('/convert', ConvertQuoteController::class)->whereIn('type', $quotes)->name('convert');
            Route::post('/{transition}', QuoteTransitionController::class)
                ->whereIn('type', $quotes)
                ->whereIn('transition', array_keys(QuoteTransitionController::TRANSITIONS))
                ->name('transition');
        });
});
