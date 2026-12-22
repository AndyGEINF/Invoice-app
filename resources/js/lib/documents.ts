import type { DocumentTypeProps, DocumentTypeValue } from '@/types/documents';

/** Título de cada listado. */
export const DOCUMENT_LIST_TITLES: Record<DocumentTypeValue, string> = {
    quote: 'Presupuestos',
    invoice: 'Facturas',
    credit_note: 'Rectificativas',
};

/** Fila del desglose por tipo impositivo, encima de los totales. */
export const TAX_ROW_CLASS = 'mb-1 flex justify-between gap-4 text-xs text-muted-foreground';

/** Nombre en singular y plural para los contadores ("1 factura", "5 facturas"). */
const COUNT_NOUNS: Record<DocumentTypeValue, [string, string]> = {
    quote: ['presupuesto', 'presupuestos'],
    invoice: ['factura', 'facturas'],
    credit_note: ['rectificativa', 'rectificativas'],
};

export function countLabel(type: DocumentTypeValue, count: number, suffix = ''): string {
    const [singular, plural] = COUNT_NOUNS[type];
    const noun = count === 1 ? singular : plural;

    return `${count} ${noun}${suffix ? ` ${suffix}` : ''}`;
}

/**
 * Texto del botón de alta. Las rectificativas no tienen alta propia: nacen de
 * la factura que corrigen.
 */
export const NEW_DOCUMENT_LABELS: Partial<Record<DocumentTypeValue, string>> = {
    quote: 'Nuevo presupuesto',
    invoice: 'Nueva factura',
};

/** Segmento de URL de cada tipo (igual que DocumentType::routeSegment() en PHP). */
export const DOCUMENT_SEGMENTS: Record<DocumentTypeValue, string> = {
    quote: 'quotes',
    invoice: 'invoices',
    credit_note: 'credit-notes',
};

/** URL de un documento: /invoices, /invoices/{id}, /invoices/{id}/edit… */
/** Acciones con URL propia bajo /{tipo}/{id}/. */
export type DocumentAction = 'edit' | 'preview' | 'pdf' | 'email' | 'issue' | 'send' | 'accept' | 'reject' | 'convert' | 'duplicate' | 'paid' | 'rectify';

export function documentUrl(type: DocumentTypeProps, id?: string, action?: DocumentAction): string {
    const base = `/${type.segment}`;

    if (!id) {
        return base;
    }

    return action ? `${base}/${id}/${action}` : `${base}/${id}`;
}
