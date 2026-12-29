import { Confirm, DataTable, Empty, ErrorState, Field, fieldClass, Kpi, Note, Page, Pagination, Panel, Select, Status, Tabs } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { bytes, dateTime, num } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type Paginated } from '@/types';
import { Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Check, Download, Loader2, RotateCcw, Save, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import { type DatasetInfo } from './imports';

type Batch = {
    id: number; code: string; dataset: string; source_type: string; original_filename: string | null; file_size?: number; status: string; sheet_name: string | null; sheets: string[] | null; headers: string[] | null; mapping: Record<string, string> | null;
    total_rows: number; valid_rows: number; invalid_rows: number; duplicate_rows: number; inserted_rows: number; updated_rows: number; error_message: string | null; attempts: number;
    created_at: string; validated_at: string | null; committed_at: string | null; duplicate_of_batch_id: number | null; user?: { name: string }; source?: { code: string; name: string }; template?: { name: string };
};
type Row = { id: number; row_number: number; raw_data: Record<string, string | number | null>; normalized_data: Record<string, unknown> | null; status: string; errors: string[] | null };
interface Props {
    batch: Batch;
    dataset: DatasetInfo;
    preview: { headers: string[]; rows: Record<string, string>[] } | { error: string } | null;
    suggestion: { mapping: Record<string, string | null>; template_id: number | null; template_name: string | null; confidence: Record<string, number> } | null;
    tab: string;
    rows: Paginated<Row> | null;
    previous: { id: number; code: string; committed_at: string | null } | null;
    runs: { id: number; status: string; result: string | null; error: string | null; created_at: string; workflow: { code: string; name: string } }[];
}

const STEPS = ['Unggah', 'Mapping kolom', 'Validasi & review', 'Commit'];

export default function ImportShow({ batch, dataset, preview, suggestion, tab, rows, previous, runs }: Props) {
    const step = batch.status === 'uploaded' ? 2 : batch.status === 'validated' ? 3 : batch.status === 'committed' ? 4 : batch.status === 'failed' ? (batch.validated_at ? 3 : 2) : 1;
    const [confirm, setConfirm] = useState<null | 'commit' | 'cancel'>(null);
    const [busy, setBusy] = useState(false);
    const post = (url: string, data: Record<string, unknown> = {}) => {
        setBusy(true);
        router.post(url, data as never, { preserveScroll: true, onFinish: () => (setBusy(false), setConfirm(null)) });
    };
    const previewErr = preview && 'error' in preview ? preview.error : null;
    const pv = preview && !('error' in preview) ? preview : null;

    return (
        <Page
            title={`Batch ${batch.code}`}
            subtitle={<>{dataset.label} · {batch.original_filename ?? batch.source?.name ?? batch.source_type} · diunggah {batch.user?.name ?? 'Sistem'} {dateTime(batch.created_at)}</>}
            crumbs={[{ title: 'Import Center', href: '/imports' }, { title: batch.code, href: '#' }]}
            actions={
                <>
                    <Status value={batch.status} />
                    {(batch.invalid_rows > 0 || batch.duplicate_rows > 0) && (
                        <Button variant="outline" size="sm" asChild>
                            <a href={`/imports/${batch.id}/errors.csv`}><Download className="size-4" /> Error log (CSV)</a>
                        </Button>
                    )}
                    {!['committed', 'cancelled'].includes(batch.status) && (
                        <Button variant="outline" size="sm" onClick={() => setConfirm('cancel')}><X className="size-4" /> Batalkan batch</Button>
                    )}
                </>
            }
        >
            <ol className="bg-card flex flex-wrap rounded-md border text-sm">
                {STEPS.map((s, i) => {
                    const n = i + 1;
                    const done = n < step || batch.status === 'committed';
                    return (
                        <li key={s} className={cn('flex flex-1 items-center gap-2 px-4 py-2.5', i > 0 && 'border-l', n === step && batch.status !== 'committed' && 'bg-primary/5')}>
                            <span className={cn('flex size-6 items-center justify-center rounded-full border text-xs', done ? 'bg-[var(--ok)] border-transparent text-white' : n === step ? 'border-primary text-primary font-semibold' : 'text-muted-foreground')}>
                                {done ? <Check className="size-3.5" /> : n}
                            </span>
                            <span className={n === step ? 'font-medium' : 'text-muted-foreground'}>{s}</span>
                        </li>
                    );
                })}
            </ol>

            {batch.error_message && <ErrorState><b>Gagal:</b> {batch.error_message}{batch.status === 'failed' && batch.mapping && <Button size="sm" variant="outline" className="ml-3" disabled={busy} onClick={() => post(`/imports/${batch.id}/retry`)}><RotateCcw className="size-3.5" /> Coba lagi</Button>}</ErrorState>}
            {previous && (
                <Note tone="warn">
                    File identik pernah diimpor sebagai <Link className="underline" href={`/imports/${previous.id}`}>{previous.code}</Link>{previous.committed_at ? ` (commit ${dateTime(previous.committed_at)})` : ''}. Melanjutkan tetap aman: baris yang sama akan memperbarui data, tidak menambah duplikat.
                </Note>
            )}

            {batch.status === 'uploaded' || (batch.status === 'failed' && !batch.validated_at) ? (
                <MappingStep key={batch.sheet_name ?? "-"} batch={batch} dataset={dataset} preview={pv} previewErr={previewErr} suggestion={suggestion} />
            ) : (
                <>
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                        <Kpi label="Total baris" value={num(batch.total_rows)} hint={batch.sheet_name ? `sheet "${batch.sheet_name}"` : undefined} />
                        <Kpi label="Valid" value={num(batch.valid_rows)} tone="ok" />
                        <Kpi label="Tidak valid" value={num(batch.invalid_rows)} tone={batch.invalid_rows ? 'bad' : 'muted'} />
                        <Kpi label="Duplikat (perlu review)" value={num(batch.duplicate_rows)} tone={batch.duplicate_rows ? 'warn' : 'muted'} />
                        <Kpi label="Baris baru" value={batch.status === 'committed' ? num(batch.inserted_rows) : '–'} hint={batch.status === 'committed' ? 'masuk ke tabel operasional' : 'setelah commit'} />
                        <Kpi label="Diperbarui" value={batch.status === 'committed' ? num(batch.updated_rows) : '–'} hint={batch.status === 'committed' ? 'kunci bisnis sudah ada' : 'setelah commit'} />
                    </div>

                    {batch.status === 'validated' && (
                        <Panel>
                            <div className="flex flex-wrap items-center gap-3">
                                <div className="min-w-0 flex-1 text-sm">
                                    <b>{num(batch.valid_rows)} baris siap di-commit.</b>{' '}
                                    {batch.invalid_rows + batch.duplicate_rows > 0 ? (
                                        <span className="text-muted-foreground">{num(batch.invalid_rows + batch.duplicate_rows)} baris bermasalah tidak ikut masuk. Perbaiki atau abaikan di tabel di bawah, atau commit sekarang tanpa baris tersebut.</span>
                                    ) : (
                                        <span className="text-muted-foreground">Semua baris lolos validasi.</span>
                                    )}
                                    {batch.template && <span className="text-muted-foreground"> Mapping: template “{batch.template.name}”.</span>}
                                </div>
                                <Button variant="outline" disabled={busy} onClick={() => post(`/imports/${batch.id}/sheet`, { sheet: batch.sheet_name ?? batch.sheets?.[0] })}>Ubah mapping</Button>
                                <Button disabled={busy || batch.valid_rows === 0} onClick={() => setConfirm('commit')}>Commit ke database <ArrowRight className="size-4" /></Button>
                            </div>
                        </Panel>
                    )}

                    {batch.status === 'committed' && (
                        <Panel title="Hasil commit & otomatisasi" description={`Commit ${dateTime(batch.committed_at)} · dampak langsung ke dashboard dan KPI`}>
                            {runs.length ? (
                                <ul className="space-y-1.5 text-sm">
                                    {runs.map((r) => (
                                        <li key={r.id} className="flex flex-wrap items-center gap-2">
                                            <Status value={r.status} />
                                            <b>{r.workflow.code}</b> {r.workflow.name}
                                            <span className="text-muted-foreground">— {r.error ?? r.result}</span>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-muted-foreground text-sm">Tidak ada workflow aktif untuk dataset ini.</p>
                            )}
                            <div className="mt-3 flex flex-wrap gap-2">
                                <Button variant="outline" size="sm" asChild><Link href="/dashboard">Lihat dashboard</Link></Button>
                                <Button variant="outline" size="sm" asChild><Link href="/workflow-runs">Riwayat eksekusi workflow</Link></Button>
                                <Button variant="outline" size="sm" asChild><Link href="/reports">Buat laporan</Link></Button>
                            </div>
                        </Panel>
                    )}

                    {rows && <RowReview batch={batch} dataset={dataset} tab={tab} rows={rows} />}
                </>
            )}

            <Confirm
                open={confirm === 'commit'}
                onOpenChange={(v) => !v && setConfirm(null)}
                title="Commit batch ke database operasional?"
                description={`${num(batch.valid_rows)} baris valid akan disimpan (upsert berdasarkan kunci bisnis). ${batch.invalid_rows + batch.duplicate_rows > 0 ? `${num(batch.invalid_rows + batch.duplicate_rows)} baris bermasalah tidak diikutkan. ` : ''}Proses berjalan dalam satu transaksi: jika gagal, tidak ada data yang tersimpan sebagian.`}
                confirmLabel="Commit sekarang"
                processing={busy}
                onConfirm={() => post(`/imports/${batch.id}/commit`)}
            />
            <Confirm
                open={confirm === 'cancel'}
                onOpenChange={(v) => !v && setConfirm(null)}
                title="Batalkan batch ini?"
                description="Batch ditandai dibatalkan. Tidak ada data yang masuk ke database operasional; staging tetap tersimpan untuk audit."
                confirmLabel="Batalkan batch"
                destructive
                processing={busy}
                onConfirm={() => post(`/imports/${batch.id}/cancel`)}
            />
        </Page>
    );
}

function MappingStep({ batch, dataset, preview, previewErr, suggestion }: { batch: Batch; dataset: DatasetInfo; preview: { headers: string[]; rows: Record<string, string>[] } | null; previewErr: string | null; suggestion: Props['suggestion'] }) {
    const form = useForm<{ mapping: Record<string, string>; save_template: boolean; template_name: string }>({
        mapping: Object.fromEntries(dataset.fields.map((f) => [f.key, suggestion?.mapping?.[f.key] ?? ''])),
        save_template: false,
        template_name: `${dataset.label} – ${batch.sheet_name ?? batch.original_filename ?? ''}`.slice(0, 110),
    });
    const used = useMemo(() => Object.values(form.data.mapping).filter(Boolean), [form.data.mapping]);
    const missing = dataset.fields.filter((f) => f.required && !form.data.mapping[f.key]);
    const sample = (h: string) => preview?.rows.slice(0, 3).map((r) => r[h]).filter((v) => v !== null && v !== '' && v !== undefined).join(' · ');

    return (
        <>
            {batch.sheets && batch.sheets.length > 1 && (
                <Panel title="Pilih worksheet" description="File ini memiliki beberapa worksheet; tiap worksheet diproses sebagai batch terpisah">
                    <div className="flex flex-wrap gap-2">
                        {batch.sheets.map((s) => (
                            <button key={s} onClick={() => router.post(`/imports/${batch.id}/sheet`, { sheet: s }, { preserveScroll: true })} className={cn('rounded-md border px-3 py-1.5 text-sm', s === batch.sheet_name ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-accent')}>
                                {s}
                            </button>
                        ))}
                    </div>
                </Panel>
            )}
            {previewErr && <ErrorState>File tidak dapat dibaca: {previewErr}</ErrorState>}
            {preview && (
                <div className="grid gap-4 xl:grid-cols-[440px_minmax(0,1fr)]">
                    <Panel
                        title="Mapping kolom"
                        description={suggestion?.template_name ? `Dipetakan otomatis dari template “${suggestion.template_name}”` : 'Saran otomatis berdasarkan nama kolom; periksa sebelum validasi'}
                    >
                        <form className="grid gap-3" onSubmit={(e) => (e.preventDefault(), form.post(`/imports/${batch.id}/validate`, { preserveScroll: true }))}>
                            {dataset.fields.map((f) => {
                                const val = form.data.mapping[f.key];
                                const conf = suggestion?.confidence?.[f.key];
                                return (
                                    <div key={f.key} className="grid grid-cols-[140px_minmax(0,1fr)] items-start gap-2">
                                        <label htmlFor={`m-${f.key}`} className="pt-2 text-sm">
                                            {f.label}
                                            {f.required && <span className="text-destructive">*</span>}
                                            <span className="text-muted-foreground block text-[11px]">{f.type}</span>
                                        </label>
                                        <div>
                                            <Select
                                                id={`m-${f.key}`}
                                                value={val}
                                                placeholder={f.required ? '— pilih kolom —' : '— tidak dipakai —'}
                                                onChange={(v) => form.setData('mapping', { ...form.data.mapping, [f.key]: v })}
                                                options={preview.headers.map((h) => ({ value: h, label: h + (used.includes(h) && h !== val ? '  (sudah dipakai)' : '') }))}
                                                className={cn(f.required && !val && 'border-destructive')}
                                            />
                                            <div className="text-muted-foreground mt-0.5 flex justify-between gap-2 text-[11px]">
                                                <span className="truncate">{val ? `contoh: ${sample(val) || '(kosong)'}` : ''}</span>
                                                {val && conf !== undefined && conf === suggestion?.confidence?.[f.key] && suggestion?.mapping?.[f.key] === val && (
                                                    <span className={conf >= 90 ? 'text-[var(--ok)]' : 'text-[var(--warn)]'}>cocok {conf}%</span>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                            {form.errors.mapping && <p className="text-destructive text-xs">{form.errors.mapping}</p>}
                            <div className="border-t pt-3">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox checked={form.data.save_template} onCheckedChange={(v) => form.setData('save_template', v === true)} />
                                    Simpan sebagai template mapping
                                </label>
                                {form.data.save_template && <input className={`${fieldClass} mt-2`} value={form.data.template_name} onChange={(e) => form.setData('template_name', e.target.value)} aria-label="Nama template" />}
                                <p className="text-muted-foreground mt-1 text-[11px]">File berikutnya dengan susunan header yang sama akan dipetakan otomatis.</p>
                            </div>
                            <Button type="submit" disabled={form.processing || missing.length > 0}>
                                {form.processing && <Loader2 className="size-4 animate-spin" />}
                                Validasi {missing.length > 0 ? `(${missing.length} kolom wajib belum dipetakan)` : 'data'}
                            </Button>
                        </form>
                    </Panel>
                    <Panel title="Pratinjau data mentah" description={`${batch.sheet_name ? `Worksheet "${batch.sheet_name}" · ` : ''}15 baris pertama · ${preview.headers.length} kolom${batch.file_size ? ' · ' + bytes(batch.file_size) : ''}`} bodyClass="p-0">
                        <div className="max-h-[560px] overflow-auto">
                            <table className="w-full text-xs">
                                <thead className="bg-muted/60 sticky top-0">
                                    <tr>
                                        <th className="text-muted-foreground px-2 py-1.5 text-left font-medium">Baris</th>
                                        {preview.headers.map((h) => {
                                            const field = dataset.fields.find((f) => form.data.mapping[f.key] === h);
                                            return (
                                                <th key={h} className="px-2 py-1.5 text-left font-medium whitespace-nowrap">
                                                    {h}
                                                    <span className={cn('block text-[10px] font-normal', field ? 'text-primary' : 'text-muted-foreground')}>{field ? `→ ${field.label}` : 'diabaikan'}</span>
                                                </th>
                                            );
                                        })}
                                    </tr>
                                </thead>
                                <tbody>
                                    {preview.rows.map((r, i) => (
                                        <tr key={i} className="border-t">
                                            <td className="text-muted-foreground px-2 py-1">{r._row}</td>
                                            {preview.headers.map((h) => (
                                                <td key={h} className="px-2 py-1 whitespace-nowrap">{r[h] ?? ''}</td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Panel>
                </div>
            )}
        </>
    );
}

function RowReview({ batch, dataset, tab, rows }: { batch: Batch; dataset: DatasetInfo; tab: string; rows: Paginated<Row> }) {
    const [edit, setEdit] = useState<Row | null>(null);
    const editable = batch.status === 'validated';
    const mapping = batch.mapping ?? {};
    const fields = dataset.fields.filter((f) => mapping[f.key]);
    const go = (t: string) => router.get(`/imports/${batch.id}`, { tab: t }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <Panel bodyClass="p-0">
            <div className="px-3 pt-2">
                <Tabs
                    current={tab}
                    onSelect={go}
                    items={[
                        { key: 'issues', label: 'Tidak valid', count: batch.invalid_rows },
                        { key: 'review', label: 'Duplikat', count: batch.duplicate_rows },
                        { key: 'valid', label: batch.status === 'committed' ? 'Tersimpan' : 'Valid', count: batch.valid_rows },
                        { key: 'skipped', label: 'Diabaikan' },
                    ]}
                />
            </div>
            {tab === 'review' && editable && batch.duplicate_rows > 0 && (
                <div className="px-3 pt-2">
                    <Note tone="warn">Baris ini memiliki kunci bisnis yang sama dengan baris lain di file ini. Baris pertama dianggap valid; abaikan duplikat atau perbaiki nilainya.</Note>
                </div>
            )}
            {rows.data.length === 0 ? (
                <Empty>{tab === 'issues' ? 'Tidak ada baris tidak valid.' : tab === 'review' ? 'Tidak ada duplikat.' : 'Tidak ada baris.'}</Empty>
            ) : (
                <DataTable
                    dense
                    rows={rows.data}
                    columns={[
                        { key: 'row_number', label: 'Baris', render: (r) => <span className="text-muted-foreground">{r.row_number}</span> },
                        ...fields.map((f) => ({ key: f.key, label: f.label, render: (r: Row) => <span className="whitespace-nowrap">{String(r.raw_data[mapping[f.key]] ?? '') || <i className="text-destructive">kosong</i>}</span> })),
                        { key: 'errors', label: 'Keterangan', render: (r) => (r.errors?.length ? <ul className="text-[var(--bad)]">{r.errors.map((e, i) => <li key={i}>{e}</li>)}</ul> : <Status value={r.status} />) },
                        ...(editable && tab !== 'valid' && tab !== 'skipped'
                            ? [{
                                  key: 'act', label: '', render: (r: Row) => (
                                      <div className="flex justify-end gap-1">
                                          <Button size="sm" variant="outline" className="h-7" onClick={() => setEdit(r)}>Perbaiki</Button>
                                          <Button size="sm" variant="ghost" className="h-7" onClick={() => router.post(`/import-rows/${r.id}/skip`, {}, { preserveScroll: true })}>Abaikan</Button>
                                      </div>
                                  ),
                              }]
                            : []),
                    ]}
                />
            )}
            <Pagination page={rows} />
            {edit && <FixDialog row={edit} fields={fields} mapping={mapping} onClose={() => setEdit(null)} />}
        </Panel>
    );
}

function FixDialog({ row, fields, mapping, onClose }: { row: Row; fields: DatasetInfo['fields']; mapping: Record<string, string>; onClose: () => void }) {
    const form = useForm({ values: Object.fromEntries(fields.map((f) => [f.key, String(row.raw_data[mapping[f.key]] ?? '')])) });
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Perbaiki baris {row.row_number}</DialogTitle>
                </DialogHeader>
                {row.errors && <ErrorState>{row.errors.join('; ')}</ErrorState>}
                <form id="fix" className="grid gap-3" onSubmit={(e) => (e.preventDefault(), form.patch(`/import-rows/${row.id}`, { preserveScroll: true, onSuccess: onClose }))}>
                    {fields.map((f) => (
                        <Field key={f.key} label={<>{f.label}{f.required && <span className="text-destructive">*</span>} <span className="text-muted-foreground font-normal">· kolom “{mapping[f.key]}”</span></>}>
                            <input className={fieldClass} value={form.data.values[f.key]} onChange={(e) => form.setData('values', { ...form.data.values, [f.key]: e.target.value })} />
                        </Field>
                    ))}
                    <p className="text-muted-foreground text-xs">Nilai asli tetap tercatat di audit log. Perubahan hanya berlaku untuk staging batch ini.</p>
                </form>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>Batal</Button>
                    <Button type="submit" form="fix" disabled={form.processing}><Save className="size-4" /> Validasi ulang baris</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
