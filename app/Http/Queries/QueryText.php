<?php

declare(strict_types=1);

namespace App\Http\Queries;

use Illuminate\Http\Request;

/**
 * Lee texto de la URL. Un valor que no es texto (`?q[]=a`) cuenta como vacío:
 * los filtros de un listado ignoran lo que no entienden, no fallan.
 */
final class QueryText
{
    public const int MAX_SEARCH_LENGTH = 100;

    public static function get(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }

    /** El texto de búsqueda (`q`), recortado; null si no hay. */
    public static function search(Request $request): ?string
    {
        $search = self::get($request, 'q');

        return $search === '' ? null : mb_substr($search, 0, self::MAX_SEARCH_LENGTH);
    }
}
