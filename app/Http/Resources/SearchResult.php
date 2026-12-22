<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Customers\Customer;
use App\Domain\Documents\Document;
use App\Http\Resources\Concerns\PresentsDocuments;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resultado de la búsqueda global: lo justo para reconocerlo y la URL a la que
 * lleva. `kind` es el tipo de documento o `customer`.
 *
 * @property Customer|Document $resource
 */
final class SearchResult extends JsonResource
{
    use PresentsDocuments;

    private const string CUSTOMER_KIND = 'customer';

    /** @return array<string, string|null> */
    public function toArray(Request $request): array
    {
        return $this->resource instanceof Customer
            ? self::customer($this->resource)
            : self::document($this->resource);
    }

    /** @return array<string, string|null> */
    private static function customer(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'kind' => self::CUSTOMER_KIND,
            'title' => $customer->legal_name,
            'subtitle' => $customer->tax_id ?? $customer->email,
            'amount' => null,
            'url' => route('customers.show', $customer->id, absolute: false),
        ];
    }

    /** @return array<string, string|null> */
    private static function document(Document $document): array
    {
        return [
            'id' => $document->id,
            'kind' => $document->type->value,
            'title' => $document->full_number ?? $document->status->label(),
            'subtitle' => self::customerName($document),
            'amount' => $document->total->format(),
            'url' => route('documents.show', [$document->type->routeSegment(), $document->id], absolute: false),
        ];
    }
}
