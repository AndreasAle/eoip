import { FilterBar } from '@/components/eoip/filter-bar';
import { DataTable, Empty, Field, fieldClass, Page, Panel } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { date } from '@/lib/format';
import { useCan } from '@/lib/can';
import { cn } from '@/lib/utils';
import { type Filters, type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Eye, FileDown, Loader2, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';

type Preview = { type: string; title: string; company: string; period: [string, string]; scope: string; generated_at: string; generated_by: string; summary: Record<string, string>; sections: { title: string; columns: string[]; rows: (string | number)[][] }[]; filters: Filters };
interface Props { types: Record<string, string>; type: string; query: Partial<Filters>; preview: Preview | null; templates: { id: number; name: string; report_type: string; filters: Partial<Filters> }[] }

export default function Center({ types, type, query, preview, templates }: Props) {
    const { org } = usePage<SharedData>().props;
    const can = useCan();
    const [busy, setBusy] = useState<string | null>(null);
    const [tplName, setTplName] = useState('');
    const latest = org?.latestDate ?? '';
    const f: Filters = preview?.filters ?? { from: query.from ?? latest, to: query.to ?? latest, region_id: query.region_id ?? null, area_id: query.area_id ?? null, store_id: query.store_id ?? null };
    const params = { type, ...Object.fromEntries(Object.entries(f).filter(([, v]) => v !== null && v !== '')) };

    const show = (t: string, extra: Record<string, unknown> = {}) => router.get('/reports', { ...params, type: t, preview: 1, ...extra } as never, { preserveScroll: true });
    const generate = (format: string) => {
        setBusy(format);
        router.post('/reports/generate', { ...params, format } as never, { onFinish: () => setBusy(null) });
    };

    return (
        <Page title="Report Center" subtitle="Pilih jenis laporan, atur periode & cakupan, pratinjau, lalu ekspor. Laporan dibuat dari data operasional yang sudah di-commit.">
            <div className="grid gap-4 xl:grid-cols-[300px_minmax(0,1fr)]">
                <div className="grid content-start gap-4">
                    <Panel title="Jenis laporan" bodyClass="p-1.5">
                        {Object.entries(types).map(([k, l]) => (
                            <button key={k} onClick={() => show(k)} className={cn('w-full rounded px-2.5 py-2 text-left text-sm', k === type ? 'bg-primary text-primary-foreground' : 'hover:bg-accent')}>{l}</button>
                        ))}
                    </Panel>
                    <Panel title="Template saya" description="Jenis + filter tersimpan" bodyClass="p-0">
                        {templates.length ? (
                            <ul className="divide-y">
                                {templates.map((t) => (
                                    <li key={t.id} className="flex items-center gap-1 px-3 py-1.5 text-sm">
                                        <button className="min-w-0 flex-1 truncate text-left hover:underline" onClick={() => router.get('/reports', { ...t.filters, type: t.report_type, preview: 1 } as never)}>{t.name}</button>
                                        <Button size="sm" variant="ghost" className="h-7" aria-label="Hapus template" onClick={() => router.delete(`/report-templates/${t.id}`, { preserveScroll: true })}><Trash2 className="size-3.5" /></Button>
                                    </li>
                                ))}
                            </ul>
                        ) : <p className="text-muted-foreground px-3 py-3 text-xs">Belum ada template.</p>}
                    </Panel>
                </div>
                <div className="grid min-w-0 content-start gap-4">
                    <FilterBar filters={f} path="/reports" extra={{ type, preview: 1 }} />
                    <Panel>
                        <div className="flex flex-wrap items-end gap-2">
                            <div className="mr-auto">
                                <div className="font-medium">{types[type]}</div>
                                <div className="text-muted-foreground text-xs">{preview ? `${date(preview.period[0])} – ${date(preview.period[1])} · ${preview.scope}` : 'Periode default mengikuti jenis laporan bila tanggal tidak diubah'}</div>
                            </div>
                            <Button variant="outline" onClick={() => show(type)}><Eye className="size-4" /> Pratinjau</Button>
                            {can('reports.generate') && ['xlsx', 'csv', 'pdf'].map((fmt) => (
                                <Button key={fmt} onClick={() => generate(fmt)} disabled={!!busy}>
                                    {busy === fmt ? <Loader2 className="size-4 animate-spin" /> : <FileDown className="size-4" />} {fmt.toUpperCase()}
                                </Button>
                            ))}
                        </div>
                        {can('reports.generate') && (
                            <form className="mt-3 flex gap-2 border-t pt-3" onSubmit={(e) => (e.preventDefault(), tplName && router.post('/report-templates', { ...params, name: tplName } as never, { preserveScroll: true, onSuccess: () => setTplName('') }))}>
                                <Field label="" className="flex-1"><input className={fieldClass} placeholder="Nama template, mis. Mingguan Area Bandung" value={tplName} onChange={(e) => setTplName(e.target.value)} aria-label="Nama template" /></Field>
                                <Button variant="outline" type="submit" disabled={!tplName}><Save className="size-4" /> Simpan sebagai template</Button>
                            </form>
                        )}
                    </Panel>
                    {preview ? (
                        <Panel title={`${preview.title} — ${preview.company}`} description={`Dibuat ${preview.generated_at} oleh ${preview.generated_by}`}>
                            {Object.keys(preview.summary).length > 0 && (
                                <dl className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
                                    {Object.entries(preview.summary).map(([k, v]) => (
                                        <div key={k} className="rounded border px-3 py-2"><dt className="text-muted-foreground text-xs">{k}</dt><dd className="num font-semibold">{v}</dd></div>
                                    ))}
                                </dl>
                            )}
                            <div className="grid gap-4">
                                {preview.sections.map((s) => (
                                    <div key={s.title}>
                                        <h3 className="mb-1 text-sm font-semibold">{s.title} <span className="text-muted-foreground font-normal">· {s.rows.length} baris</span></h3>
                                        <div className="max-h-80 overflow-auto rounded border">
                                            <DataTable dense rows={s.rows.slice(0, 50)} empty="Tidak ada data." columns={s.columns.map((c, i) => ({ key: String(i), label: c, render: (r: (string | number)[]) => r[i] }))} />
                                        </div>
                                        {s.rows.length > 50 && <p className="text-muted-foreground mt-1 text-xs">Pratinjau 50 baris pertama; file ekspor berisi seluruh baris.</p>}
                                    </div>
                                ))}
                            </div>
                        </Panel>
                    ) : (
                        <Panel><Empty>Klik <b>Pratinjau</b> untuk melihat isi laporan sebelum diekspor.</Empty></Panel>
                    )}
                </div>
            </div>
        </Page>
    );
}
