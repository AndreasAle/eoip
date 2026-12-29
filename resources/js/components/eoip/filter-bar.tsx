import { Button } from '@/components/ui/button';
import { type Filters, type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';
import { fieldClass, Select, useNavigating } from './kit';

const shift = (d: string, days: number) => {
    const [y, m, dd] = d.split('-').map(Number);
    const t = new Date(Date.UTC(y, m - 1, dd + days));
    return t.toISOString().slice(0, 10); // aman: dihitung di UTC dari tanggal-saja
};

/**
 * Filter global tanggal + hirarki organisasi. Opsi organisasi sudah dibatasi
 * server sesuai scope user; server juga menegakkan batas yang sama.
 */
export function FilterBar({ filters, extra, path }: { filters: Filters; extra?: Record<string, unknown>; path?: string }) {
    const { org } = usePage<SharedData>().props;
    const [f, setF] = useState(filters);
    const busy = useNavigating();
    useEffect(() => setF(filters), [filters]);

    const apply = (next: Partial<Filters>) => {
        const merged = { ...f, ...next };
        setF(merged);
        const q: Record<string, unknown> = { ...extra, from: merged.from, to: merged.to };
        if (merged.store_id) q.store_id = merged.store_id;
        else if (merged.area_id) q.area_id = merged.area_id;
        else if (merged.region_id) q.region_id = merged.region_id;
        router.get(path ?? window.location.pathname, q as never, { preserveState: true, preserveScroll: true, replace: true });
    };

    if (!org) return null;
    const latest = org.latestDate;
    const areas = org.areas.filter((a) => !f.region_id || a.region_id === Number(f.region_id));
    const stores = org.stores.filter((s) => (!f.area_id ? !f.region_id || areas.some((a) => a.id === s.area_id) : s.area_id === Number(f.area_id)));
    const presets = [
        { label: '7 hari', from: shift(latest, -6), to: latest },
        { label: '30 hari', from: shift(latest, -29), to: latest },
        { label: 'Bulan ini', from: latest.slice(0, 8) + '01', to: latest },
        { label: '90 hari', from: shift(latest, -89), to: latest },
        { label: '12 bulan', from: shift(latest, -364), to: latest },
    ];

    return (
        <div className="bg-card flex flex-wrap items-end gap-2 rounded-md border p-2.5">
            <div className="flex flex-wrap gap-1">
                {presets.map((p) => (
                    <button
                        key={p.label}
                        onClick={() => apply({ from: p.from, to: p.to })}
                        className={`h-9 rounded-md border px-2.5 text-xs font-medium ${f.from === p.from && f.to === p.to ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-accent'}`}
                    >
                        {p.label}
                    </button>
                ))}
            </div>
            <label className="grid gap-0.5 text-[11px]">
                <span className="text-muted-foreground">Dari</span>
                <input type="date" value={f.from} max={f.to} onChange={(e) => e.target.value && apply({ from: e.target.value })} className={`${fieldClass} w-36`} />
            </label>
            <label className="grid gap-0.5 text-[11px]">
                <span className="text-muted-foreground">Sampai</span>
                <input type="date" value={f.to} min={f.from} onChange={(e) => e.target.value && apply({ to: e.target.value })} className={`${fieldClass} w-36`} />
            </label>
            {org.regions.length > 1 && (
                <label className="grid gap-0.5 text-[11px]">
                    <span className="text-muted-foreground">Regional</span>
                    <Select className="w-44" value={f.region_id} placeholder="Semua regional" options={org.regions.map((r) => ({ value: r.id, label: r.name }))} onChange={(v) => apply({ region_id: v ? Number(v) : null, area_id: null, store_id: null })} />
                </label>
            )}
            {areas.length > 1 && (
                <label className="grid gap-0.5 text-[11px]">
                    <span className="text-muted-foreground">Area</span>
                    <Select className="w-44" value={f.area_id} placeholder="Semua area" options={areas.map((a) => ({ value: a.id, label: a.name }))} onChange={(v) => apply({ area_id: v ? Number(v) : null, store_id: null })} />
                </label>
            )}
            {stores.length > 1 && (
                <label className="grid gap-0.5 text-[11px]">
                    <span className="text-muted-foreground">Toko</span>
                    <Select className="w-52" value={f.store_id} placeholder="Semua toko" options={stores.map((s) => ({ value: s.id, label: `${s.code} · ${s.name}` }))} onChange={(v) => apply({ store_id: v ? Number(v) : null })} />
                </label>
            )}
            <Button variant="ghost" size="sm" className="h-9" onClick={() => apply({ from: shift(latest, -29), to: latest, region_id: null, area_id: null, store_id: null })}>
                <RotateCcw className="size-3.5" /> Reset
            </Button>
            {busy && <span className="text-muted-foreground ml-auto self-center text-xs">Memuat…</span>}
        </div>
    );
}
