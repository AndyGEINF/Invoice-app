import { router } from '@inertiajs/react';
import { FileMinus, FilePlus, FileSignature, FileText, Loader2, Search, UserPlus, Users } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { ComponentType, KeyboardEvent } from 'react';

import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { SEARCH_DEBOUNCE_MS } from '@/lib/use-debounced-search';
import { cn } from '@/lib/utils';
import type { SearchResult, SearchResultKind } from '@/types/search';

const SEARCH_URL = '/search';

type Icon = ComponentType<{ className?: string }>;

interface Option {
    key: string;
    title: string;
    subtitle: string | null;
    amount: string | null;
    url: string;
    icon: Icon;
}

interface OptionGroup {
    label: string;
    options: Option[];
}

/** Lo que se ofrece al abrir, antes de escribir. */
const QUICK_ACTIONS: OptionGroup = {
    label: 'Crear',
    options: [
        { key: 'new-invoice', title: 'Nueva factura', subtitle: null, amount: null, url: '/invoices/create', icon: FilePlus },
        { key: 'new-quote', title: 'Nuevo presupuesto', subtitle: null, amount: null, url: '/quotes/create', icon: FileSignature },
        { key: 'new-customer', title: 'Nuevo cliente', subtitle: null, amount: null, url: '/customers/create', icon: UserPlus },
    ],
};

/** Grupos de resultados, en el orden en que se muestran. */
const KINDS: { kind: SearchResultKind; label: string; icon: Icon }[] = [
    { kind: 'customer', label: 'Clientes', icon: Users },
    { kind: 'invoice', label: 'Facturas', icon: FileText },
    { kind: 'quote', label: 'Presupuestos', icon: FileSignature },
    { kind: 'credit_note', label: 'Rectificativas', icon: FileMinus },
];

function groupResults(results: SearchResult[]): OptionGroup[] {
    return KINDS.map(({ kind, label, icon }) => ({
        label,
        options: results
            .filter((result) => result.kind === kind)
            .map(({ id, title, subtitle, amount, url }) => ({ key: `${kind}-${id}`, title, subtitle, amount, url, icon })),
    })).filter((group) => group.options.length > 0);
}

/**
 * Búsqueda global: facturas, presupuestos, rectificativas y clientes desde
 * cualquier página. Se maneja con el teclado (↑ ↓ Intro Esc).
 */
export function CommandPalette({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            {/* Anclada arriba: al cambiar el número de resultados, el campo no se mueve. */}
            <DialogContent showCloseButton={false} className="top-[10vh] translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl">
                <DialogTitle className="sr-only">Buscar</DialogTitle>
                <DialogDescription className="sr-only">Busca facturas, presupuestos, rectificativas y clientes.</DialogDescription>
                {/* Se monta al abrir, así que cada vez empieza vacía. */}
                <PaletteBody onClose={() => onOpenChange(false)} />
            </DialogContent>
        </Dialog>
    );
}

function PaletteBody({ onClose }: { onClose: () => void }) {
    const [query, setQuery] = useState('');
    // `null` mientras no haya respuesta para lo escrito.
    const [results, setResults] = useState<SearchResult[] | null>(null);
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const [active, setActive] = useState(0);
    const list = useRef<HTMLDivElement>(null);
    const listId = useId();

    const text = query.trim();
    const groups = text === '' ? [QUICK_ACTIONS] : groupResults(results ?? []);
    const options = groups.flatMap((group) => group.options);

    // Busca al dejar de escribir y cancela la petición anterior.
    useEffect(() => {
        if (text === '') {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setLoading(true);
            fetch(`${SEARCH_URL}?q=${encodeURIComponent(text)}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(`Búsqueda fallida (${response.status})`);
                    }

                    return response.json() as Promise<SearchResult[]>;
                })
                .then((found) => {
                    setResults(found);
                    setFailed(false);
                    setActive(0);
                    setLoading(false);
                })
                .catch(() => {
                    // Cancelada porque se siguió escribiendo: la siguiente ya está en marcha.
                    if (!controller.signal.aborted) {
                        setResults([]);
                        setFailed(true);
                        setLoading(false);
                    }
                });
        }, SEARCH_DEBOUNCE_MS);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [text]);

    // La opción activa siempre a la vista al moverse con las flechas.
    useEffect(() => {
        list.current?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
    }, [active]);

    function changeQuery(value: string) {
        setQuery(value);
        setActive(0);

        if (value.trim() === '') {
            setResults(null);
            setFailed(false);
            setLoading(false);
        }
    }

    function choose(option: Option | undefined) {
        if (option) {
            onClose();
            router.visit(option.url);
        }
    }

    function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive((index) => Math.min(index + 1, Math.max(options.length - 1, 0)));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((index) => Math.max(index - 1, 0));
        } else if (event.key === 'Enter') {
            event.preventDefault();
            choose(options[active]);
        }
    }

    return (
        <>
            <div className="flex items-center gap-3 border-b px-4">
                {loading ? (
                    <Loader2 aria-hidden className="size-4 shrink-0 animate-spin text-muted-foreground" />
                ) : (
                    <Search aria-hidden className="size-4 shrink-0 text-muted-foreground" />
                )}
                <input
                    role="combobox"
                    aria-expanded={options.length > 0}
                    aria-controls={listId}
                    aria-activedescendant={options.length > 0 ? `${listId}-${active}` : undefined}
                    aria-label="Buscar facturas, presupuestos y clientes"
                    value={query}
                    onChange={(event) => changeQuery(event.target.value)}
                    onKeyDown={onKeyDown}
                    placeholder="Número, cliente o NIF"
                    autoComplete="off"
                    spellCheck={false}
                    // 16 px en móvil: por debajo, iOS amplía la página al enfocar.
                    className="h-12 w-full bg-transparent text-base outline-none placeholder:text-muted-foreground sm:text-sm"
                />
            </div>

            <div ref={list} id={listId} role="listbox" aria-label="Resultados" className="max-h-[min(24rem,60vh)] overflow-y-auto p-1.5">
                {groups.map((group) => (
                    <div key={group.label} role="group" aria-label={group.label} className="pb-1">
                        <p aria-hidden className="px-2.5 py-1.5 text-xs text-muted-foreground">
                            {group.label}
                        </p>
                        {group.options.map((option) => {
                            const index = options.indexOf(option);

                            return (
                                <PaletteOption
                                    key={option.key}
                                    id={`${listId}-${index}`}
                                    option={option}
                                    active={index === active}
                                    onHover={() => setActive(index)}
                                    onSelect={() => choose(option)}
                                />
                            );
                        })}
                    </div>
                ))}
            </div>

            <PaletteMessage searching={text !== '' && results === null} failed={failed} empty={text !== '' && options.length === 0} />
        </>
    );
}

/** Lo que se dice cuando no hay lista que enseñar. Se anuncia a los lectores de pantalla. */
function PaletteMessage({ searching, failed, empty }: { searching: boolean; failed: boolean; empty: boolean }) {
    let message: string | null = null;

    if (failed) {
        message = 'No se ha podido buscar. Inténtalo de nuevo.';
    } else if (searching) {
        message = 'Buscando…';
    } else if (empty) {
        message = 'Sin resultados';
    }

    return (
        <p role="status" className={cn(message && 'px-4 pt-1 pb-6 text-center text-muted-foreground')}>
            {message}
        </p>
    );
}

function PaletteOption({ id, option, active, onHover, onSelect }: { id: string; option: Option; active: boolean; onHover: () => void; onSelect: () => void }) {
    return (
        <div
            id={id}
            role="option"
            aria-selected={active}
            // `move` y no `enter`: al desplazar la lista con las flechas, el ratón quieto no roba la selección.
            onPointerMove={active ? undefined : onHover}
            onClick={onSelect}
            className={cn('flex cursor-pointer items-center gap-3 rounded-lg px-2.5 py-2', active && 'bg-accent text-accent-foreground')}
        >
            <option.icon className="size-4 shrink-0 opacity-70" />
            <span className="min-w-0 flex-1">
                <span className="block truncate font-medium">{option.title}</span>
                {option.subtitle ? <span className={cn('block truncate text-xs', active ? 'opacity-80' : 'text-muted-foreground')}>{option.subtitle}</span> : null}
            </span>
            {option.amount ? <span className="shrink-0 tabular-nums">{option.amount}</span> : null}
        </div>
    );
}
