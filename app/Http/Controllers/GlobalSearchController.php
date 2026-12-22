<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Shared\Contracts\Clock;
use App\Http\Queries\GlobalSearchQuery;
use App\Http\Resources\SearchResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Búsqueda global de la paleta Ctrl+K: como mucho 20 resultados entre clientes,
 * facturas, rectificativas y presupuestos. Sin texto devuelve una lista vacía.
 */
final class GlobalSearchController extends Controller
{
    public function __invoke(Request $request, Clock $clock): JsonResponse
    {
        $query = GlobalSearchQuery::fromRequest($request);

        if ($query->isEmpty()) {
            return response()->json([]);
        }

        $customers = $query->customers();
        $documents = $query->documents($clock->today(), GlobalSearchQuery::MAX_RESULTS - $customers->count());

        return response()->json(
            $customers->concat($documents)
                ->map(static fn ($found): array => (new SearchResult($found))->resolve($request))
                ->values(),
        );
    }
}
