import { Head, Link, router } from '@inertiajs/react';
import { Clock, PencilLine, Plus, Search } from 'lucide-react';
import type { ComponentType } from 'react';

import { RowStatus } from '@/components/documents/StatusBadge';
import { PageHeader } from '@/components/PageHeader';
import { Pagination } from '@/components/Pagination';
import { StatCard } from '@/components/StatCard';
import type { Tone } from '@/components/StatusPill';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDate } from '@/lib/dates';
import { DOCUMENT_LIST_TITLES, NEW_DOCUMENT_LABELS, countLabel, documentUrl } from '@/lib/documents';
import { useDebouncedSearch } from '@/lib/use-debounced-search';
import { cn } from '@/lib/utils';
import type {
    AlertGroup,
    DocumentAlerts,
    DocumentFilters,
    DocumentRow,
    DocumentTotals,
    DocumentTypeProps,
    Paginated,
    SeriesOption,
} from '@/types/documents';

interface Option {
    value: string;
    label: string;
}

interface Props {
    type: DocumentTypeProps;
    documents: Paginated<DocumentRow>;
    filters: DocumentFilters;
    totals: DocumentTotals;
    alerts: DocumentAlerts;
    series: SeriesOption[];
    options: { statuses: Option[]; payment_statuses: Option[] };
}

/** Valor de los desplegables para "sin filtro" (Radix no admite valores vacíos). */
const ALL = 'all';

type FilterKey = keyof DocumentFilters;

/**
 * Lo que cambia entre facturas y presupuestos: las tarjetas significan cosas
 * distintas (ver DocumentIndexQuery::totals) y la fecha clave es el
 * vencimiento o la validez.
 */
const FISCAL_COPY = {
    totals: ['Importe emitido', 'Pendiente de cobro', 'Vencido'],
    dateColumn: 'Vencimiento',
    overdue: ['vencida', 'vencidas'],
    overdueSubtitle: 'pendiente de cobro',
    pendingDrafts: 'sin emitir',
} as const;

const QUOTE_COPY = {
    totals: ['Presupuestado', 'Aceptado sin facturar', 'Caducado'],
    dateColumn: 'Válido hasta',
    overdue: ['caducado', 'caducados'],
    overdueSubtitle: 'ya no se pueden aceptar',
    pendingDrafts: 'sin enviar',
} as const;

export default function DocumentIndex({ type, documents, filters, totals, alerts, series, options }: Props) {
    const newLabel = NEW_DOCUMENT_LABELS[type.value];
    const isQuote = type.value === 'quote';
    const copy = isQuote ? QUOTE_COPY : FISCAL_COPY;
    const keyDate = (row: DocumentRow): string | null => (isQuote ? row.valid_until : row.due_date);

    function applyFilters(changes: Partial<Record<FilterKey, string | null>>) {
        const next = Object.fromEntries(
            Object.entries({ ...filters, ...changes }).filter(([, value]) => value !== null && value !== '' && value !== ALL),
        );

        router.get(documentUrl(type), next, { preserveState: true, preserveScroll: true, replace: true });
    }

    const [search, setSearch] = useDebouncedSearch(filters.q ?? '', (q) => applyFilters({ q }));

    const hasFilters = Object.values(filters).some((value) => value !== null);

    return (
        <>
            <Head title={DOCUMENT_LIST_TITLES[type.value]} />

            <PageHeader
                title={DOCUMENT_LIST_TITLES[type.value]}
                description={hasFilters ? `${countLabel(type.value, totals.count)} con estos filtros` : countLabel(type.value, totals.count)}
                actions={
                    newLabel ? (
                        <Button asChild>
                            <Link href={`${documentUrl(type)}/create`}>
                                <Plus aria-hidden />
                                {newLabel}
                            </Link>
                        </Button>
                    ) : null
                }
            />

            <section aria-label="Totales" className="mb-4 grid gap-3 sm:grid-cols-3">
                <StatCard label={copy.totals[0]} value={totals.sum_total_formatted} tone="info" />
                <StatCard label={copy.totals[1]} value={totals.sum_pending_formatted} tone="warning" />
                <StatCard label={copy.totals[2]} value={totals.sum_overdue_formatted} tone="danger" />
            </section>

            <section aria-label="Filtros" className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-6">
                <div className="col-span-2">
                    <Label htmlFor="q" className="mb-1.5 text-xs text-muted-foreground">
                        Buscar
                    </Label>
                    <div className="relative">
                        <Search aria-hidden className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            id="q"
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Número, cliente o NIF"
                            className="bg-card pl-8"
                        />
                    </div>
                </div>

                <FilterSelect
                    id="status"
                    label="Estado"
                    value={filters.status}
                    options={options.statuses}
                    onChange={(value) => applyFilters({ status: value })}
                />
                {options.payment_statuses.length > 0 ? (
                    <FilterSelect
                        id="payment_status"
                        label="Cobro"
                        value={filters.payment_status}
                        options={options.payment_statuses}
                        onChange={(value) => applyFilters({ payment_status: value })}
                    />
                ) : null}

                <div>
                    <Label htmlFor="from" className="mb-1.5 text-xs text-muted-foreground">
                        Desde
                    </Label>
                    <Input
                        id="from"
                        type="date"
                        value={filters.from ?? ''}
                        onChange={(event) => applyFilters({ from: event.target.value })}
                        className="bg-card"
                    />
                </div>
                <div>
                    <Label htmlFor="to" className="mb-1.5 text-xs text-muted-foreground">
                        Hasta
                    </Label>
                    <Input id="to" type="date" value={filters.to ?? ''} onChange={(event) => applyFilters({ to: event.target.value })} className="bg-card" />
                </div>

                {series.length > 1 ? (
                    <FilterSelect
                        id="series_id"
                        label="Serie"
                        value={filters.series_id}
                        options={series.map((item) => ({ value: item.id, label: item.code }))}
                        onChange={(value) => applyFilters({ series_id: value })}
                    />
                ) : null}
            </section>

            {documents.data.length === 0 ? (
                <p className="rounded-lg border border-dashed bg-card p-10 text-center text-muted-foreground">
                    {hasFilters ? 'Ningún documento coincide con los filtros.' : 'Todavía no hay documentos.'}
                </p>
            ) : (
                <div className="overflow-hidden rounded-lg border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <HeadCell>Nº</HeadCell>
                                <HeadCell className="hidden sm:table-cell">Cliente</HeadCell>
                                <HeadCell className="text-right">Importe</HeadCell>
                                <HeadCell className="hidden text-right sm:table-cell">Fecha</HeadCell>
                                <HeadCell className="hidden text-right lg:table-cell">{copy.dateColumn}</HeadCell>
                                <HeadCell className="hidden text-right sm:table-cell">Estado</HeadCell>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {documents.data.map((row) => (
                                <TableRow key={row.id} className="cursor-pointer" onClick={() => router.visit(documentUrl(type, row.id))}>
                                    <TableCell className="px-3 py-3 sm:px-4">
                                        <Link
                                            href={documentUrl(type, row.id)}
                                            className="font-medium text-primary hover:underline"
                                            onClick={(event) => event.stopPropagation()}
                                        >
                                            {row.full_number ?? 'Borrador'}
                                        </Link>
                                        {/* En móvil, dos columnas: número y cliente | importe y estado. */}
                                        <span className="block max-w-44 truncate text-xs text-muted-foreground sm:hidden">
                                            {row.customer_name ?? 'Sin cliente'}
                                        </span>
                                    </TableCell>
                                    <TableCell className="hidden max-w-44 truncate px-3 py-3 sm:px-4 sm:table-cell md:max-w-72">
                                        {row.customer_name ?? 'Sin cliente'}
                                    </TableCell>
                                    <TableCell className="px-3 py-3 text-right sm:px-4">
                                        <span className="font-semibold tabular-nums">{row.total_formatted}</span>
                                        <span className="mt-1 block sm:hidden">
                                            <RowStatus
                                                status={row.status}
                                                statusLabel={row.status_label}
                                                paymentStatus={row.payment_status}
                                                paymentStatusLabel={row.payment_status_label}
                                                isExpired={row.is_expired}
                                            />
                                        </span>
                                    </TableCell>
                                    <TableCell className="hidden px-3 py-3 sm:px-4 text-right text-muted-foreground tabular-nums sm:table-cell">
                                        {formatDate(row.issue_date) || '—'}
                                    </TableCell>
                                    <TableCell className="hidden px-3 py-3 sm:px-4 text-right text-muted-foreground tabular-nums lg:table-cell">
                                        {formatDate(keyDate(row)) || '—'}
                                    </TableCell>
                                    <TableCell className="hidden px-3 py-3 text-right sm:table-cell sm:px-4">
                                        <RowStatus
                                            status={row.status}
                                            statusLabel={row.status_label}
                                            paymentStatus={row.payment_status}
                                            paymentStatusLabel={row.payment_status_label}
                                            isExpired={row.is_expired}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}

            <Pagination page={documents} />

            {alerts.overdue.count > 0 || alerts.drafts.count > 0 ? (
                <section aria-label="Avisos" className="mt-6 grid gap-4 md:grid-cols-2">
                    {alerts.overdue.count > 0 ? (
                        <AlertCard
                            tone="danger"
                            icon={Clock}
                            title={countLabel(type.value, alerts.overdue.count, alerts.overdue.count === 1 ? copy.overdue[0] : copy.overdue[1])}
                            subtitle={`Valor: ${alerts.overdue.sum_formatted}, ${copy.overdueSubtitle}`}
                            group={alerts.overdue}
                            type={type}
                            detail={(row) => `${isQuote ? 'Caducó' : 'Venció'} el ${formatDate(keyDate(row))}`}
                        />
                    ) : null}
                    {alerts.drafts.count > 0 ? (
                        <AlertCard
                            tone="info"
                            icon={PencilLine}
                            title={`${alerts.drafts.count} ${alerts.drafts.count === 1 ? 'borrador' : 'borradores'} ${copy.pendingDrafts}`}
                            subtitle={`Valor: ${alerts.drafts.sum_formatted}`}
                            group={alerts.drafts}
                            type={type}
                            detail={() => 'Borrador'}
                        />
                    ) : null}
                </section>
            ) : null}
        </>
    );
}

function HeadCell({ className, children }: { className?: string; children: string }) {
    return <TableHead className={cn('h-10 px-3 text-xs sm:px-4 font-medium tracking-wide text-muted-foreground uppercase', className)}>{children}</TableHead>;
}

const ALERT_CLASSES: Partial<Record<Tone, { card: string; icon: string; title: string }>> = {
    danger: { card: 'border-danger/25 bg-danger-soft/60', icon: 'bg-danger-soft text-danger', title: 'text-danger-strong' },
    info: { card: 'border-info/25 bg-info-soft/60', icon: 'bg-info-soft text-info', title: 'text-info-strong' },
};

/** Tarjeta de aviso bajo la tabla: qué pide atención y los documentos más urgentes. */
function AlertCard({
    tone,
    icon: Icon,
    title,
    subtitle,
    group,
    type,
    detail,
}: {
    tone: 'danger' | 'info';
    icon: ComponentType<{ className?: string }>;
    title: string;
    subtitle: string;
    group: AlertGroup;
    type: DocumentTypeProps;
    detail: (row: DocumentRow) => string;
}) {
    const classes = ALERT_CLASSES[tone];

    return (
        <div className={cn('rounded-lg border p-4', classes?.card)}>
            <div className="mb-3 flex items-start gap-3">
                <span className={cn('flex size-8 shrink-0 items-center justify-center rounded-full', classes?.icon)}>
                    <Icon className="size-4" />
                </span>
                <div>
                    <p className={cn('font-semibold', classes?.title)}>{title}</p>
                    <p className="text-sm text-muted-foreground">{subtitle}</p>
                </div>
            </div>
            <ul className="flex flex-col gap-1.5">
                {group.items.map((row) => (
                    <li key={row.id}>
                        <Link
                            href={documentUrl(type, row.id)}
                            className="flex items-center justify-between gap-3 rounded-lg bg-card px-3 py-2 text-sm transition-colors hover:bg-muted"
                        >
                            <span className="min-w-0">
                                <span className="block truncate font-medium">{row.customer_name ?? 'Sin cliente'}</span>
                                <span className="block text-xs text-muted-foreground">
                                    {row.full_number ? `${row.full_number} · ` : ''}
                                    {detail(row)}
                                </span>
                            </span>
                            <span className="shrink-0 font-semibold tabular-nums">{row.total_formatted}</span>
                        </Link>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function FilterSelect({
    id,
    label,
    value,
    options,
    onChange,
}: {
    id: string;
    label: string;
    value: string | null;
    options: Option[];
    onChange: (value: string) => void;
}) {
    return (
        <div>
            <Label htmlFor={id} className="mb-1.5 text-xs text-muted-foreground">
                {label}
            </Label>
            <Select value={value ?? ALL} onValueChange={onChange}>
                <SelectTrigger id={id} className="w-full bg-card">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>Todos</SelectItem>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
