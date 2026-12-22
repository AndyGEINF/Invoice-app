import type { DocumentTypeValue } from '@/types/documents';

/** Tipo de un resultado de la búsqueda global: un documento o un cliente. */
export type SearchResultKind = DocumentTypeValue | 'customer';

/** Resultado de `GET /search?q=` (app/Http/Resources/SearchResult.php). */
export interface SearchResult {
    id: string;
    kind: SearchResultKind;
    /** Número del documento ("Borrador" si aún no tiene) o nombre del cliente. */
    title: string;
    /** Cliente del documento, o NIF o email del cliente. */
    subtitle: string | null;
    /** Total ya formateado; null en los clientes. */
    amount: string | null;
    url: string;
}
