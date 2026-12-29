import { Empty, Field, fieldClass, Page, Pagination, Panel, Status, Tabs } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { dateTime } from '@/lib/format';
import { type Paginated } from '@/types';
import { router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

type A = {
    id: number; status: string; note: string | null; submitted_at: string | null; decided_at: string | null; submitted_by: number; approvable_type: string;
    approvable: { id: number; code: string; title: string; format: string; filters: Record<string, string> | null } | null;
    submitter?: { name: string }; reviewer?: { name: string };
    histories: { id: number; from_status: string | null; to_status: string; note: string | null; created_at: string; user?: { name: string } }[];
};
interface Props { approvals: Paginated<A>; status: string; canDecide: boolean; userId: number }

export default function Approvals({ approvals, status, canDecide, userId }: Props) {
    return (
        <Page title="Approvals" subtitle="Alur: Draft → Submitted → Under review → Approved / Rejected / Revision required. Pengaju tidak dapat menyetujui pengajuannya sendiri; seluruh riwayat tersimpan.">
            <Tabs current={status} onSelect={(s) => router.get('/approvals', { status: s }, { preserveState: true })} items={[{ key: 'pending', label: 'Menunggu' }, { key: 'revision_required', label: 'Perlu revisi' }, { key: 'approved', label: 'Disetujui' }, { key: 'rejected', label: 'Ditolak' }, { key: 'all', label: 'Semua' }]} />
            {approvals.data.length === 0 ? <Panel><Empty>Tidak ada pengajuan pada status ini.</Empty></Panel> : approvals.data.map((a) => <ApprovalCard key={a.id} a={a} canDecide={canDecide} userId={userId} />)}
            <Pagination page={approvals} />
        </Page>
    );
}

function ApprovalCard({ a, canDecide, userId }: { a: A; canDecide: boolean; userId: number }) {
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const go = (to: string) => (setBusy(true), router.post(`/approvals/${a.id}/transition`, { to, note }, { preserveScroll: true, onFinish: () => setBusy(false) }));
    const own = a.submitted_by === userId;
    const decidable = canDecide && !own && ['submitted', 'under_review'].includes(a.status);
    return (
        <Panel bodyClass="p-0">
            <div className="flex flex-wrap items-center gap-3 border-b px-4 py-2.5">
                <Status value={a.status} />
                <span className="font-medium">{a.approvable?.title ?? 'Objek dihapus'}</span>
                <span className="text-muted-foreground text-xs">{a.approvable?.code} · {a.approvable?.filters?.from} s.d. {a.approvable?.filters?.to}</span>
                <span className="text-muted-foreground ml-auto text-xs">Diajukan {a.submitter?.name} · {dateTime(a.submitted_at)}</span>
                {a.approvable && <Button size="sm" variant="outline" className="h-7" asChild><a href={`/reports/${a.approvable.id}/download`}><Download className="size-3.5" /> {a.approvable.format.toUpperCase()}</a></Button>}
            </div>
            <div className="grid gap-4 p-4 lg:grid-cols-[minmax(0,1fr)_380px]">
                <ol className="space-y-2 text-sm">
                    {a.histories.map((h) => (
                        <li key={h.id} className="flex gap-3">
                            <span className="text-muted-foreground w-32 shrink-0 text-xs">{dateTime(h.created_at)}</span>
                            <span className="flex flex-wrap items-center gap-1">{h.from_status && <><Status value={h.from_status} />→</>}<Status value={h.to_status} /> <span className="text-muted-foreground text-xs">oleh {h.user?.name ?? 'Sistem'}</span></span>
                            {h.note && <span className="italic">“{h.note}”</span>}
                        </li>
                    ))}
                </ol>
                {decidable ? (
                    <div className="grid content-start gap-2">
                        <Field label="Catatan reviewer" hint="Wajib untuk penolakan atau permintaan revisi"><textarea rows={2} className={`${fieldClass} h-auto py-2`} value={note} onChange={(e) => setNote(e.target.value)} /></Field>
                        <div className="flex flex-wrap gap-2">
                            {a.status === 'submitted' && <Button size="sm" variant="outline" disabled={busy} onClick={() => go('under_review')}>Mulai review</Button>}
                            <Button size="sm" disabled={busy} onClick={() => go('approved')}>Setujui</Button>
                            <Button size="sm" variant="outline" disabled={busy || !note} onClick={() => go('revision_required')}>Minta revisi</Button>
                            <Button size="sm" variant="destructive" disabled={busy || !note} onClick={() => go('rejected')}>Tolak</Button>
                        </div>
                    </div>
                ) : (
                    <p className="text-muted-foreground text-xs">{own && ['submitted', 'under_review'].includes(a.status) ? 'Menunggu keputusan reviewer. Anda tidak dapat memutuskan pengajuan sendiri.' : a.status === 'revision_required' && own ? 'Perbaiki laporan lalu ajukan ulang dari Generated Reports.' : a.decided_at ? `Diputuskan ${a.reviewer?.name ?? ''} · ${dateTime(a.decided_at)}` : ''}</p>
                )}
            </div>
        </Panel>
    );
}
