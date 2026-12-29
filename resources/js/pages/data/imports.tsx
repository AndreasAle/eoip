import { DataTable, Field, fieldClass, Note, Page, Pagination, Panel, Select, Status } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { bytes, dateTime, num } from '@/lib/format';
import { type Paginated } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { Download, FileSpreadsheet, Loader2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';

export type DatasetInfo = { key: string; label: string; fields: { key: string; label: string; type: string; required: boolean; aliases: string[] }[] };
type Batch = { id: number; code: string; dataset: string; source_type: string; original_filename: string | null; status: string; total_rows: number; valid_rows: number; invalid_rows: number; duplicate_rows: number; inserted_rows: number; updated_rows: number; created_at: string; committed_at: string | null; duplicate_of_batch_id: number | null; user?: { name: string }; source?: { code: string; name: string } };
interface Props {
    batches: Paginated<Batch>;
    filters: { status?: string; dataset?: string; q?: string };
    datasets: DatasetInfo[];
    sources: { id: number; code: string; name: string; dataset: string }[];
    samples: { name: string; url: string; size: number }[];
}

const sampleNotes: Record<string, string> = {
    'daily_sales.xlsx': 'Penjualan · 2 worksheet dengan format kolom berbeda',
    'daily_sales_problematic.xlsx': 'Penjualan · berisi duplikat, kolom kosong & tipe salah',
    'store_targets.xlsx': 'Target bulanan toko',
    'inventory_report.xlsx': 'Snapshot stok mingguan',
    'employee_attendance.xlsx': 'Absensi karyawan (sintetis)',
    'operational_audit.xlsx': 'Temuan audit operasional',
};

export default function Imports({ batches, filters, datasets, sources, samples }: Props) {
    const fileRef = useRef<HTMLInputElement>(null);
    const [drag, setDrag] = useState(false);
    const form = useForm<{ file: File | null; dataset: string; data_source_id: string }>({ file: null, dataset: datasets[0]?.key ?? '', data_source_id: '' });
    const [q, setQ] = useState(filters.q ?? '');
    const nav = (extra: Record<string, unknown>) => router.get('/imports', { ...filters, q, ...extra } as never, { preserveState: true, replace: true });

    const pick = (f: File | undefined) => {
        if (!f) return;
        form.setData('file', f);
        // tebak dataset dari nama file supaya pengguna tidak salah pilih
        const n = f.name.toLowerCase();
        const guess = n.includes('target') ? 'targets' : n.includes('invent') || n.includes('stok') ? 'inventory' : n.includes('attend') || n.includes('absen') ? 'attendance' : n.includes('audit') || n.includes('temuan') ? 'audit' : n.includes('sales') || n.includes('penjualan') ? 'sales' : null;
        if (guess && datasets.some((d) => d.key === guess)) form.setData((d) => ({ ...d, file: f, dataset: guess }));
    };
    const ds = datasets.find((d) => d.key === form.data.dataset);

    return (
        <Page title="Import Center" subtitle="Unggah Excel/CSV → pilih worksheet → mapping kolom → validasi → review → commit. Data hanya masuk ke tabel operasional setelah commit.">
            <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
                <Panel title="Unggah file baru">
                    <form
                        className="grid gap-3 md:grid-cols-[minmax(0,1fr)_260px]"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post('/imports', { forceFormData: true });
                        }}
                    >
                        <div
                            onDragOver={(e) => (e.preventDefault(), setDrag(true))}
                            onDragLeave={() => setDrag(false)}
                            onDrop={(e) => (e.preventDefault(), setDrag(false), pick(e.dataTransfer.files[0]))}
                            onClick={() => fileRef.current?.click()}
                            className={`flex min-h-36 cursor-pointer flex-col items-center justify-center gap-1.5 rounded-md border-2 border-dashed p-4 text-center text-sm ${drag ? 'border-primary bg-primary/5' : 'hover:bg-muted/40'}`}
                            role="button"
                            tabIndex={0}
                        >
                            <input ref={fileRef} type="file" accept=".xlsx,.xls,.csv,.txt" className="hidden" onChange={(e) => pick(e.target.files?.[0])} data-testid="file-input" />
                            {form.data.file ? (
                                <>
                                    <FileSpreadsheet className="text-primary size-7" />
                                    <span className="font-medium">{form.data.file.name}</span>
                                    <span className="text-muted-foreground text-xs">{bytes(form.data.file.size)} · klik untuk mengganti</span>
                                </>
                            ) : (
                                <>
                                    <Upload className="text-muted-foreground size-7" />
                                    <span className="font-medium">Seret file ke sini atau klik untuk memilih</span>
                                    <span className="text-muted-foreground text-xs">.xlsx, .xls, .csv · maks. 20 MB · maks. 20.000 baris</span>
                                </>
                            )}
                            {form.errors.file && <span className="text-destructive text-xs">{form.errors.file}</span>}
                        </div>
                        <div className="grid content-start gap-3">
                            <Field label="Jenis data *" error={form.errors.dataset}>
                                <Select value={form.data.dataset} onChange={(v) => form.setData('dataset', v)} options={datasets.map((d) => ({ value: d.key, label: d.label }))} />
                            </Field>
                            <Field label="Sumber data" hint="Opsional; untuk pelacakan asal data">
                                <Select value={form.data.data_source_id} placeholder="—" onChange={(v) => form.setData('data_source_id', v)} options={sources.filter((s) => s.dataset === form.data.dataset).map((s) => ({ value: s.id, label: `${s.code} · ${s.name}` }))} />
                            </Field>
                            <Button type="submit" disabled={!form.data.file || form.processing}>
                                {form.processing ? <Loader2 className="size-4 animate-spin" /> : <Upload className="size-4" />}
                                Unggah & lanjut ke mapping
                            </Button>
                            {form.progress && <div className="text-muted-foreground text-xs">Mengunggah {form.progress.percentage}%</div>}
                        </div>
                    </form>
                    {ds && (
                        <div className="text-muted-foreground mt-3 text-xs">
                            Kolom yang dikenali untuk <b className="text-foreground">{ds.label}</b>:{' '}
                            {ds.fields.map((f) => (
                                <span key={f.key} className="mr-2 inline-block">
                                    {f.label}
                                    {f.required && <span className="text-destructive">*</span>}
                                </span>
                            ))}
                        </div>
                    )}
                </Panel>
                <Panel title="File contoh" description="Data sintetis untuk mencoba alur impor" bodyClass="p-0">
                    <ul className="divide-y">
                        {samples.map((s) => (
                            <li key={s.name} className="flex items-center gap-2 px-3 py-2 text-xs">
                                <FileSpreadsheet className="text-muted-foreground size-4 shrink-0" />
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate font-medium">{s.name}</span>
                                    <span className="text-muted-foreground">{sampleNotes[s.name] ?? ''} · {bytes(s.size)}</span>
                                </span>
                                <a href={s.url} download className="hover:bg-accent rounded p-1.5" aria-label={`Unduh ${s.name}`}>
                                    <Download className="size-3.5" />
                                </a>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </div>

            <Panel title="Riwayat impor" bodyClass="p-0" actions={
                <div className="flex gap-2">
                    <form onSubmit={(e) => (e.preventDefault(), nav({ page: 1 }))}>
                        <input className={`${fieldClass} h-8 w-48`} placeholder="Cari kode / nama file…" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari batch" />
                    </form>
                    <Select className="h-8 w-36" value={filters.status} placeholder="Semua status" onChange={(v) => nav({ status: v || undefined, page: 1 })} options={['uploaded', 'validated', 'committed', 'failed', 'cancelled'].map((s) => ({ value: s, label: s }))} aria-label="Status" />
                    <Select className="h-8 w-40" value={filters.dataset} placeholder="Semua dataset" onChange={(v) => nav({ dataset: v || undefined, page: 1 })} options={datasets.map((d) => ({ value: d.key, label: d.label }))} aria-label="Dataset" />
                </div>
            }>
                <DataTable
                    rows={batches.data}
                    empty="Belum ada impor. Unggah file di atas atau gunakan file contoh."
                    onRowClick={(b) => router.get(`/imports/${b.id}`)}
                    columns={[
                        { key: 'code', label: 'Batch', render: (b) => <span className="font-medium whitespace-nowrap">{b.code}</span> },
                        { key: 'file', label: 'File / sumber', render: (b) => <span>{b.original_filename ?? b.source?.name ?? '–'}<span className="text-muted-foreground block text-xs">{datasets.find((d) => d.key === b.dataset)?.label ?? b.dataset} · {b.source_type}{b.duplicate_of_batch_id ? ' · file pernah diimpor' : ''}</span></span> },
                        { key: 'total_rows', label: 'Baris', align: 'right', render: (b) => num(b.total_rows) },
                        { key: 'valid_rows', label: 'Valid', align: 'right', render: (b) => num(b.valid_rows) },
                        { key: 'invalid_rows', label: 'Error', align: 'right', render: (b) => <span className={b.invalid_rows ? 'font-semibold text-[var(--bad)]' : ''}>{num(b.invalid_rows)}</span> },
                        { key: 'duplicate_rows', label: 'Duplikat', align: 'right', render: (b) => <span className={b.duplicate_rows ? 'font-semibold text-[var(--warn)]' : ''}>{num(b.duplicate_rows)}</span> },
                        { key: 'committed', label: 'Baru / update', align: 'right', render: (b) => (b.status === 'committed' ? `${num(b.inserted_rows)} / ${num(b.updated_rows)}` : '–') },
                        { key: 'status', label: 'Status', render: (b) => <Status value={b.status} /> },
                        { key: 'user', label: 'Oleh', render: (b) => <span className="whitespace-nowrap">{b.user?.name ?? 'Sistem'}<span className="text-muted-foreground block text-xs">{dateTime(b.created_at)}</span></span> },
                    ]}
                />
                <Pagination page={batches} />
            </Panel>
            <Note>Mengunggah file yang sama dua kali aman: sistem mendeteksi file identik (hash) dan commit memakai upsert per kunci bisnis (mis. toko + tanggal + kategori), sehingga data tidak berlipat.</Note>
        </Page>
    );
}
