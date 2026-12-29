import { DataTable, Kpi, Page, Panel, Status } from '@/components/eoip/kit';
import { date, num, pct } from '@/lib/format';
import { Link } from '@inertiajs/react';

interface Props {
    byDataset: { dataset: string; batches: number; total: number; valid: number; invalid: number; dup: number; failed: number }[];
    topErrors: { error: string; count: number }[];
    freshness: { dataset: string; label: string; latest: string | null }[];
    completeness: { date: string; missingSales: { code: string; name: string }[]; missingTargets: { code: string; name: string }[] };
    review: number;
}

export default function Quality({ byDataset, topErrors, freshness, completeness, review }: Props) {
    const tot = byDataset.reduce((a, r) => ({ total: a.total + Number(r.total), valid: a.valid + Number(r.valid), invalid: a.invalid + Number(r.invalid), failed: a.failed + Number(r.failed) }), { total: 0, valid: 0, invalid: 0, failed: 0 });
    const age = (d: string | null) => (d ? Math.round((new Date(completeness.date).getTime() - new Date(d.length === 7 ? d + '-01' : d).getTime()) / 864e5) : null);
    return (
        <Page title="Data Quality" subtitle="Kelengkapan, kesegaran, dan tingkat error data impor (30 hari terakhir)">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                <Kpi label="Baris diproses" value={num(tot.total)} />
                <Kpi label="Tingkat valid" value={pct(tot.total ? (tot.valid / tot.total) * 100 : null)} tone={tot.total && tot.valid / tot.total < 0.95 ? 'warn' : 'ok'} />
                <Kpi label="Baris error" value={num(tot.invalid)} tone={tot.invalid ? 'warn' : 'ok'} />
                <Kpi label="Duplikat menunggu review" value={num(review)} tone={review ? 'warn' : 'ok'} href="/imports" />
                <Kpi label={`Toko tanpa data ${date(completeness.date)}`} value={num(completeness.missingSales.length)} tone={completeness.missingSales.length ? 'bad' : 'ok'} />
            </div>
            <div className="grid gap-4 xl:grid-cols-2">
                <Panel title="Kualitas per dataset" bodyClass="p-0">
                    <DataTable dense rows={byDataset} empty="Belum ada impor 30 hari terakhir." columns={[
                        { key: 'dataset', label: 'Dataset' }, { key: 'batches', label: 'Batch', align: 'right' }, { key: 'total', label: 'Baris', align: 'right', render: (r) => num(Number(r.total)) },
                        { key: 'rate', label: 'Valid', align: 'right', render: (r) => pct(Number(r.total) ? (Number(r.valid) / Number(r.total)) * 100 : null) },
                        { key: 'invalid', label: 'Error', align: 'right' }, { key: 'dup', label: 'Duplikat', align: 'right' }, { key: 'failed', label: 'Batch gagal', align: 'right' },
                    ]} />
                </Panel>
                <Panel title="Kesegaran data" description={`Dibanding tanggal data terakhir ${date(completeness.date)}`} bodyClass="p-0">
                    <DataTable dense rows={freshness} columns={[
                        { key: 'label', label: 'Data' }, { key: 'latest', label: 'Terakhir', render: (r) => (r.latest && r.latest.length === 7 ? r.latest : date(r.latest)) },
                        { key: 'age', label: 'Status', render: (r) => { const a = age(r.latest); return r.dataset === 'targets' ? <Status tone={completeness.missingTargets.length ? 'warn' : 'ok'} label={completeness.missingTargets.length ? `${completeness.missingTargets.length} toko belum ada target bulan ini` : 'Lengkap'} /> : a === null ? '–' : <Status tone={a <= 1 ? 'ok' : a <= 7 ? 'warn' : 'bad'} label={a <= 1 ? 'Terkini' : `${a} hari tertinggal`} />; } },
                    ]} />
                </Panel>
                <Panel title="Kesalahan paling sering" bodyClass="p-0">
                    <DataTable dense rows={topErrors} empty="Tidak ada error validasi." columns={[{ key: 'error', label: 'Pesan validasi' }, { key: 'count', label: 'Jumlah', align: 'right' }]} />
                </Panel>
                <Panel title={`Toko tanpa data penjualan ${date(completeness.date)}`} bodyClass="p-0">
                    <DataTable dense rows={completeness.missingSales} empty="Semua toko aktif sudah mengirim data." columns={[{ key: 'code', label: 'Kode' }, { key: 'name', label: 'Toko' }]} />
                    {completeness.missingSales.length > 0 && <p className="text-muted-foreground border-t px-3 py-2 text-xs">Unggah data lewat <Link className="text-primary hover:underline" href="/imports">Import Center</Link>.</p>}
                </Panel>
            </div>
        </Page>
    );
}
