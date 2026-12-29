import { Kpi, Page, Panel, Status } from '@/components/eoip/kit';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';

type Store = { code: string; name: string; city: string | null; format: string; active: boolean; employees: number };
type Area = { id: number; code: string; name: string; manager: string | null; stores: Store[] };
type Region = { id: number; code: string; name: string; manager: string | null; areas: Area[] };
interface Props { tree: Region[]; departments: { code: string; name: string; n: number }[]; totals: Record<string, number> }

export default function Organization({ tree, departments, totals }: Props) {
    const [open, setOpen] = useState<Record<string, boolean>>({ [tree[0]?.areas[0]?.code ?? '']: true });
    return (
        <Page title="Organization Structure" subtitle="Hirarki Regional → Area → Toko perusahaan fiktif PT Sentra Ritel Nusantara. Perubahan dilakukan melalui Master Data.">
            <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
                <Kpi label="Regional" value={totals.regions} /><Kpi label="Area" value={totals.areas} /><Kpi label="Toko" value={totals.stores} /><Kpi label="Karyawan" value={totals.employees} /><Kpi label="Departemen" value={totals.departments} />
            </div>
            <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_320px]">
                <div className="grid content-start gap-3">
                    {tree.map((r) => (
                        <Panel key={r.id} title={`${r.code} · ${r.name}`} description={`Regional Manager: ${r.manager ?? '–'} · ${r.areas.length} area`} bodyClass="p-0">
                            {r.areas.map((a) => (
                                <div key={a.id} className="border-b last:border-0">
                                    <button onClick={() => setOpen({ ...open, [a.code]: !open[a.code] })} className="hover:bg-muted/40 flex w-full items-center gap-2 px-4 py-2 text-left text-sm" aria-expanded={!!open[a.code]}>
                                        <ChevronRight className={`size-4 transition-transform ${open[a.code] ? 'rotate-90' : ''}`} />
                                        <b>{a.code}</b> {a.name}
                                        <span className="text-muted-foreground ml-auto text-xs">Area Manager: {a.manager ?? '–'} · {a.stores.length} toko · {a.stores.reduce((s, x) => s + x.employees, 0)} karyawan</span>
                                    </button>
                                    {open[a.code] && (
                                        <div className="grid gap-2 px-4 pb-3 pl-10 sm:grid-cols-2 lg:grid-cols-3">
                                            {a.stores.map((s) => (
                                                <div key={s.code} className="rounded border px-3 py-2 text-xs">
                                                    <div className="flex items-center gap-1.5"><b>{s.code}</b>{!s.active && <Status label="Nonaktif" tone="muted" />}</div>
                                                    <div>{s.name}</div>
                                                    <div className="text-muted-foreground">{s.city} · {s.format} · {s.employees} karyawan</div>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            ))}
                        </Panel>
                    ))}
                </div>
                <Panel title="Departemen" bodyClass="p-0">
                    <ul className="divide-y text-sm">{departments.map((d) => <li key={d.code} className="flex justify-between px-4 py-2"><span>{d.name}</span><span className="num text-muted-foreground">{d.n}</span></li>)}</ul>
                </Panel>
            </div>
        </Page>
    );
}
