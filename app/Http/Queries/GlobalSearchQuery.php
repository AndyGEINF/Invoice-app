<?php

declare(strict_types=1);

namespace App\Http\Queries;

use App\Domain\Customers\Customer;
use App\Domain\Documents\Document;
use App\Http\Controllers\Customers\CustomerIndexController;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Búsqueda global (Ctrl+K): facturas, rectificativas y presupuestos por número
 * o cliente, y clientes activos por nombre, NIF o email.
 *
 * Reutiliza los filtros de los listados, así que encuentra lo mismo que ellos.
 */
final readonly class GlobalSearchQuery
{
    /** Tope de resultados entre clientes y documentos. */
    public const int MAX_RESULTS = 20;

    /** Los clientes ocupan como mucho estos huecos; el resto es para documentos. */
    public const int MAX_CUSTOMERS = 5;

    public function __construct(private CatalogIndexQuery $filters) {}

    public static function fromRequest(Request $request): self
    {
        return new self(CatalogIndexQuery::fromRequest($request));
    }

    /** Sin texto no se busca nada: la paleta enseña sus accesos rápidos. */
    public function isEmpty(): bool
    {
        return $this->filters->search === null;
    }

    /** @return Collection<int, Customer> */
    public function customers(): Collection
    {
        return $this->filters
            ->search(Customer::query()->active(), CustomerIndexController::SEARCH_COLUMNS)
            ->orderBy('legal_name')
            ->limit(self::MAX_CUSTOMERS)
            ->get()
            ->toBase();
    }

    /**
     * Los documentos más recientes que coinciden, de cualquier tipo.
     *
     * @return Collection<int, Document>
     */
    public function documents(CarbonImmutable $today, int $limit): Collection
    {
        return (new DocumentIndexQuery(search: $this->filters->search))
            ->apply(Document::query(), $today)
            ->with('customer')
            ->latest('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->toBase();
    }
}
