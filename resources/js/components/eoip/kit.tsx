import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowDownRight, ArrowUpRight, Inbox, Loader2 } from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';

/* ---------- Page shell ---------- */
export function Page({ title, subtitle, crumbs, actions, children, toolbar }: { title: string; subtitle?: ReactNode; crumbs?: BreadcrumbItem[]; actions?: ReactNode; toolbar?: ReactNode; children: ReactNode }) {
    return (
        <AppLayout breadcrumbs={crumbs ?? [{ title, href: '#' }]}>
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-[1480px] flex-col gap-4 p-4 lg:p-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div className="min-w-0">
                        <h1 className="text-[22px] leading-tight font-semibold tracking-tight">{title}</h1>
                        {subtitle && <p className="text-muted-foreground mt-0.5 text-sm">{subtitle}</p>}
                    </div>
                    {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                </div>
                {toolbar}
                {children}
            </div>
        </AppLayout>
    );
}

/* ---------- Panel (card) ---------- */
export function Panel({ title, description, actions, children, className, bodyClass, id }: { title?: ReactNode; description?: ReactNode; actions?: ReactNode; children: ReactNode; className?: string; bodyClass?: string; id?: string }) {
    return (
        <section id={id} className={cn('bg-card min-w-0 rounded-md border', className)}>
            {(title || actions) && (
                <div className="flex flex-wrap items-start justify-between gap-2 border-b px-4 py-2.5">
                    <div className="min-w-0">
                        {title && <h2 className="text-sm font-semibold">{title}</h2>}
                        {description && <p className="text-muted-foreground text-xs">{description}</p>}
                    </div>
                    {actions && <div className="flex items-center gap-2 text-xs">{actions}</div>}
                </div>
            )}
            <div className={cn('p-4', bodyClass)}>{children}</div>
        </section>
    );
}

/* ---------- KPI ---------- */
type Tone = 'ok' | 'warn' | 'bad' | 'muted' | 'neutral';
const toneText: Record<Tone, string> = { ok: 'text-[var(--ok)]', warn: 'text-[var(--warn)]', bad: 'text-[var(--bad)]', muted: 'text-muted-foreground', neutral: 'text-foreground' };

export function Kpi({ label, value, delta, deltaLabel, hint, tone = 'neutral', href, invert }: { label: string; value: ReactNode; delta?: number | null; deltaLabel?: string; hint?: ReactNode; tone?: Tone; href?: string; invert?: boolean }) {
    const up = (delta ?? 0) >= 0;
    const good = invert ? !up : up;
    const body = (
        <div className="bg-card hover:border-foreground/20 flex h-full flex-col gap-1 rounded-md border px-4 py-3 transition-colors">
            <div className="text-muted-foreground text-xs font-medium">{label}</div>
            <div className={cn('num text-2xl leading-tight font-semibold tracking-tight', toneText[tone])}>{value}</div>
            <div className="text-muted-foreground flex flex-wrap items-center gap-x-2 text-xs">
                {delta !== undefined && delta !== null && (
                    <span className={cn('num inline-flex items-center font-medium', good ? 'text-[var(--ok)]' : 'text-[var(--bad)]')}>
                        {up ? <ArrowUpRight className="size-3.5" /> : <ArrowDownRight className="size-3.5" />}
                        {(delta > 0 ? '+' : '') + delta.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%
                    </span>
                )}
                {deltaLabel && <span>{deltaLabel}</span>}
                {hint && <span>{hint}</span>}
            </div>
        </div>
    );
    return href ? <Link href={href} className="block h-full">{body}</Link> : body;
}

/* ---------- Status badge ---------- */
const statusStyles: Record<string, string> = {
    ok: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-400',
    warn: 'bg-amber-50 text-amber-800 ring-amber-600/25 dark:bg-amber-500/10 dark:text-amber-400',
    bad: 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-500/10 dark:text-red-400',
    info: 'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-400',
    muted: 'bg-slate-100 text-slate-600 ring-slate-500/20 dark:bg-slate-500/10 dark:text-slate-400',
};
const statusMap: Record<string, [string, keyof typeof statusStyles]> = {
    committed: ['Committed', 'ok'], validated: ['Tervalidasi', 'info'], uploaded: ['Diunggah', 'muted'], failed: ['Gagal', 'bad'], cancelled: ['Dibatalkan', 'muted'],
    valid: ['Valid', 'ok'], invalid: ['Tidak valid', 'bad'], duplicate: ['Duplikat', 'warn'], skipped: ['Diabaikan', 'muted'], pending: ['Menunggu', 'muted'],
    success: ['Berhasil', 'ok'], running: ['Berjalan', 'info'],
    open: ['Terbuka', 'info'], in_progress: ['Dikerjakan', 'warn'], resolved: ['Selesai', 'ok'], closed: ['Ditutup', 'muted'], overdue: ['Overdue', 'bad'],
    draft: ['Draft', 'muted'], submitted: ['Diajukan', 'info'], under_review: ['Direview', 'warn'], approved: ['Disetujui', 'ok'], rejected: ['Ditolak', 'bad'], revision_required: ['Perlu revisi', 'warn'],
    critical: ['Kritis', 'bad'], warning: ['Peringatan', 'warn'], info: ['Info', 'info'],
    kritis: ['Kritis', 'bad'], tinggi: ['Tinggi', 'warn'], sedang: ['Sedang', 'info'], rendah: ['Rendah', 'muted'],
    not_configured: ['Belum dikonfigurasi', 'muted'],
};

export function Status({ value, label, tone }: { value?: string | null; label?: string; tone?: keyof typeof statusStyles }) {
    const [l, t] = statusMap[value ?? ''] ?? [label ?? value ?? '–', tone ?? 'muted'];
    return <span className={cn('inline-flex items-center rounded px-1.5 py-0.5 text-[11px] font-medium whitespace-nowrap ring-1 ring-inset', statusStyles[tone ?? t])}>{label ?? l}</span>;
}

/* ---------- Table ---------- */
export type Col<T> = { key: string; label: ReactNode; render?: (row: T) => ReactNode; align?: 'right' | 'left' | 'center'; className?: string };

export function DataTable<T>({ columns, rows, empty, rowKey, onRowClick, rowClass, dense }: { columns: Col<T>[]; rows: T[]; empty?: ReactNode; rowKey?: (r: T, i: number) => string | number; onRowClick?: (r: T) => void; rowClass?: (r: T) => string; dense?: boolean }) {
    if (!rows.length) return <Empty>{empty ?? 'Tidak ada data untuk filter ini.'}</Empty>;
    return (
        <div className="overflow-x-auto">
            <table className="w-full border-collapse text-sm">
                <thead>
                    <tr className="bg-muted/60 border-b">
                        {columns.map((c) => (
                            <th key={c.key} className={cn('text-muted-foreground px-3 py-2 text-left text-xs font-medium whitespace-nowrap', c.align === 'right' && 'text-right', c.align === 'center' && 'text-center')}>
                                {c.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r, i) => (
                        <tr
                            key={rowKey ? rowKey(r, i) : i}
                            onClick={onRowClick ? () => onRowClick(r) : undefined}
                            className={cn('hover:bg-muted/40 border-b last:border-0', onRowClick && 'cursor-pointer', rowClass?.(r))}
                        >
                            {columns.map((c) => (
                                <td key={c.key} className={cn('px-3 align-top', dense ? 'py-1.5' : 'py-2', c.align === 'right' && 'num text-right whitespace-nowrap', c.align === 'center' && 'text-center', c.className)}>
                                    {c.render ? c.render(r) : ((r as Record<string, ReactNode>)[c.key] ?? '–')}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function Pagination<T>({ page }: { page: Paginated<T> }) {
    if (page.last_page <= 1) return page.total ? <div className="text-muted-foreground border-t px-3 py-2 text-xs">{page.total} baris</div> : null;
    return (
        <div className="flex flex-wrap items-center justify-between gap-2 border-t px-3 py-2 text-xs">
            <span className="text-muted-foreground">
                {page.from}–{page.to} dari {page.total.toLocaleString('id-ID')}
            </span>
            <div className="flex flex-wrap gap-1">
                {page.links.map((l, i) => (
                    <Link
                        key={i}
                        href={l.url ?? '#'}
                        preserveScroll
                        preserveState
                        className={cn('min-w-7 rounded border px-2 py-1 text-center', l.active ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-accent', !l.url && 'pointer-events-none opacity-40')}
                        dangerouslySetInnerHTML={{ __html: l.label.replace('&laquo; Previous', '‹').replace('Next &raquo;', '›').replace('pagination.previous', '‹').replace('pagination.next', '›') }}
                    />
                ))}
            </div>
        </div>
    );
}

export function Empty({ children, action }: { children: ReactNode; action?: ReactNode }) {
    return (
        <div className="text-muted-foreground flex flex-col items-center justify-center gap-2 px-4 py-10 text-center text-sm">
            <Inbox className="size-6 opacity-50" />
            <div>{children}</div>
            {action}
        </div>
    );
}

export function ErrorState({ children }: { children: ReactNode }) {
    return <div className="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">{children}</div>;
}

export function Note({ children, tone = 'info' }: { children: ReactNode; tone?: 'info' | 'warn' }) {
    return (
        <div className={cn('rounded-md border px-3 py-2 text-xs', tone === 'warn' ? 'border-amber-300/60 bg-amber-50 text-amber-900 dark:bg-amber-500/10 dark:text-amber-300' : 'bg-muted/50 text-muted-foreground')}>
            {children}
        </div>
    );
}

/* ---------- Form controls ---------- */
export const fieldClass =
    'border-input bg-card focus-visible:ring-ring/40 h-9 w-full rounded-md border px-2.5 text-sm shadow-xs outline-none focus-visible:ring-[3px] disabled:opacity-50';

export function Field({ label, error, children, hint, className }: { label: ReactNode; error?: string; hint?: ReactNode; children: ReactNode; className?: string }) {
    return (
        <label className={cn('grid gap-1 text-sm', className)}>
            <span className="text-xs font-medium">{label}</span>
            {children}
            {hint && <span className="text-muted-foreground text-xs">{hint}</span>}
            {error && <span className="text-destructive text-xs">{error}</span>}
        </label>
    );
}

export function Select({ value, onChange, options, placeholder, className, id, ...rest }: { value: string | number | null | undefined; onChange: (v: string) => void; options: { value: string | number; label: string }[]; placeholder?: string; className?: string; id?: string; disabled?: boolean; 'aria-label'?: string }) {
    return (
        <select id={id} value={value ?? ''} onChange={(e) => onChange(e.target.value)} className={cn(fieldClass, 'pr-7', className)} {...rest}>
            {placeholder !== undefined && <option value="">{placeholder}</option>}
            {options.map((o) => (
                <option key={o.value} value={o.value}>
                    {o.label}
                </option>
            ))}
        </select>
    );
}

/* ---------- Confirm dialog ---------- */
export function Confirm({ open, onOpenChange, title, description, confirmLabel = 'Lanjutkan', destructive, onConfirm, processing, children }: { open: boolean; onOpenChange: (v: boolean) => void; title: string; description?: ReactNode; confirmLabel?: string; destructive?: boolean; onConfirm: () => void; processing?: boolean; children?: ReactNode }) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    {description && <DialogDescription>{description}</DialogDescription>}
                </DialogHeader>
                {children}
                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)}>
                        Batal
                    </Button>
                    <Button variant={destructive ? 'destructive' : 'default'} onClick={onConfirm} disabled={processing}>
                        {processing && <Loader2 className="size-4 animate-spin" />}
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ---------- Tabs (link-based) ---------- */
export function Tabs({ items, current, onSelect }: { items: { key: string; label: ReactNode; count?: number }[]; current: string; onSelect: (k: string) => void }) {
    return (
        <div className="flex gap-1 overflow-x-auto border-b" role="tablist">
            {items.map((t) => (
                <button
                    key={t.key}
                    role="tab"
                    aria-selected={current === t.key}
                    onClick={() => onSelect(t.key)}
                    className={cn('-mb-px border-b-2 px-3 py-2 text-sm whitespace-nowrap', current === t.key ? 'border-primary text-foreground font-medium' : 'text-muted-foreground hover:text-foreground border-transparent')}
                >
                    {t.label}
                    {t.count !== undefined && <span className="bg-muted ml-1.5 rounded px-1.5 text-xs">{t.count.toLocaleString('id-ID')}</span>}
                </button>
            ))}
        </div>
    );
}

/* ---------- Loading skeleton saat navigasi Inertia ---------- */
export function useNavigating() {
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        const a = router.on('start', () => setBusy(true));
        const b = router.on('finish', () => setBusy(false));
        return () => {
            a();
            b();
        };
    }, []);
    return busy;
}

export function SkeletonBlock({ className }: { className?: string }) {
    return <div className={cn('bg-muted animate-pulse rounded', className)} />;
}

export function Bar({ value, max = 100, tone }: { value: number | null; max?: number; tone?: Tone }) {
    const w = value === null ? 0 : Math.max(0, Math.min(100, (value / max) * 100));
    const color = tone === 'ok' ? 'bg-[var(--ok)]' : tone === 'warn' ? 'bg-[var(--warn)]' : tone === 'bad' ? 'bg-[var(--bad)]' : 'bg-primary';
    return (
        <div className="bg-muted h-1.5 w-full overflow-hidden rounded">
            <div className={cn('h-full rounded', color)} style={{ width: `${w}%` }} />
        </div>
    );
}
