import { DataTable, fieldClass, Page, Pagination, Panel, Select, Status } from '@/components/eoip/kit';
import { dateTime } from '@/lib/format';
import { type Paginated } from '@/types';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type L = { id: number; category: string; action: string; subject_type: string | null; subject_id: number | null; description: string; changes: Record<string, unknown> | null; ip_address: string | null; created_at: string; user?: { name: string; role: string } };
interface Props { logs: Paginated<L>; filters: { category?: string; user_id?: string; q?: string; from?: string; to?: string }; users: { id: number; name: string }[]; counts: Record<string, number> }

const CAT: Record<string, string> = { auth: 'Login', data: 'Data', import: 'Impor', workflow: 'Workflow', approval: 'Approval', report: 'Laporan', admin: 'Admin' };

export default function Audit({ logs, filters, users, counts }: Props) {
    const [q, setQ] = useState(filters.q ?? '');
    const [open, setOpen] = useState<number | null>(null);
    const nav = (x: Record<string, unknown>) => router.get('/admin/audit-logs', { ...filters, q, ...x } as never, { preserveState: true, replace: true });
    return (
        <Page title="Audit Logs" subtitle="Jejak audit permanen (append-only): siapa melakukan apa, kapan, dan perubahan datanya. Tidak ada fitur edit atau hapus.">
            <Panel bodyClass="p-0">
                <div className="flex flex-wrap gap-2 border-b p-2.5">
                    <form onSubmit={(e) => (e.preventDefault(), nav({ page: 1 }))}><input className={`${fieldClass} w-60`} placeholder="Cari deskripsi…" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari" /></form>
                    <Select className="w-44" value={filters.category} placeholder="Semua kategori" onChange={(v) => nav({ category: v || undefined, page: 1 })} options={Object.entries(CAT).map(([value, l]) => ({ value, label: `${l} (${counts[value] ?? 0})` }))} aria-label="Kategori" />
                    <Select className="w-48" value={filters.user_id} placeholder="Semua pengguna" onChange={(v) => nav({ user_id: v || undefined, page: 1 })} options={users.map((u) => ({ value: u.id, label: u.name }))} aria-label="Pengguna" />
                    <input type="date" className={`${fieldClass} w-40`} value={filters.from ?? ''} onChange={(e) => nav({ from: e.target.value || undefined, page: 1 })} aria-label="Dari" />
                    <input type="date" className={`${fieldClass} w-40`} value={filters.to ?? ''} onChange={(e) => nav({ to: e.target.value || undefined, page: 1 })} aria-label="Sampai" />
                </div>
                <DataTable
                    dense
                    rows={logs.data}
                    columns={[
                        { key: 'created_at', label: 'Waktu', render: (l) => <span className="whitespace-nowrap">{dateTime(l.created_at)}</span> },
                        { key: 'category', label: 'Kategori', render: (l) => <Status label={CAT[l.category] ?? l.category} tone={l.action.includes('fail') || l.action === 'blocked' ? 'bad' : 'muted'} /> },
                        { key: 'action', label: 'Aksi', render: (l) => <span className="font-mono text-xs">{l.action}</span> },
                        { key: 'description', label: 'Deskripsi', render: (l) => (
                            <span>
                                {l.description}
                                {l.changes && <button className="text-primary ml-2 text-xs hover:underline" onClick={() => setOpen(open === l.id ? null : l.id)}>{open === l.id ? 'tutup' : 'detail perubahan'}</button>}
                                {open === l.id && <pre className="bg-muted mt-1 max-h-60 overflow-auto rounded p-2 text-[11px]">{JSON.stringify(l.changes, null, 2)}</pre>}
                            </span>
                        ) },
                        { key: 'user', label: 'Pengguna', render: (l) => l.user?.name ?? 'Sistem' },
                        { key: 'ip_address', label: 'IP', render: (l) => <span className="text-muted-foreground text-xs">{l.ip_address ?? '–'}</span> },
                    ]}
                />
                <Pagination page={logs} />
            </Panel>
        </Page>
    );
}
