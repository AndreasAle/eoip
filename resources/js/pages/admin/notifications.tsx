import { Empty, Note, Page, Pagination, Panel, Select, Status, Tabs } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { dateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type Paginated } from '@/types';
import { router } from '@inertiajs/react';
import { CheckCheck } from 'lucide-react';

type N = { id: number; type: string; severity: string; title: string; body: string | null; link: string | null; read_at: string | null; created_at: string };
interface Props { notifications: Paginated<N>; filters: { state?: string; type?: string }; types: string[]; channels: { channel: string; is_configured: boolean; is_enabled: boolean }[] }

const sev: Record<string, 'bad' | 'warn' | 'ok' | 'info'> = { critical: 'bad', warning: 'warn', success: 'ok', info: 'info' };
const chLabel: Record<string, string> = { in_app: 'In-app', email: 'Email', whatsapp: 'WhatsApp' };

export default function Notifications({ notifications, filters, types, channels }: Props) {
    const nav = (x: Record<string, unknown>) => router.get('/notifications', { ...filters, ...x } as never, { preserveState: true, replace: true });
    return (
        <Page title="Notifications" subtitle="Notifikasi untuk akun Anda dari workflow, impor, laporan, dan approval." actions={<Button variant="outline" onClick={() => router.post('/notifications/read-all', {}, { preserveScroll: true })}><CheckCheck className="size-4" /> Tandai semua dibaca</Button>}>
            <Note>
                Kanal pengiriman:{' '}
                {channels.map((c) => (
                    <span key={c.channel} className="mr-3 inline-flex items-center gap-1">{chLabel[c.channel] ?? c.channel} <Status tone={c.is_configured && c.is_enabled ? 'ok' : 'muted'} label={c.is_configured && c.is_enabled ? 'aktif' : 'adapter, belum dikonfigurasi'} /></span>
                ))}
            </Note>
            <Panel bodyClass="p-0">
                <div className="flex flex-wrap items-end justify-between gap-2 px-3 pt-2">
                    <Tabs current={filters.state ?? 'all'} onSelect={(s) => nav({ state: s === 'all' ? undefined : s, page: 1 })} items={[{ key: 'all', label: 'Semua' }, { key: 'unread', label: 'Belum dibaca' }]} />
                    <Select className="mb-2 h-8 w-52" value={filters.type} placeholder="Semua jenis" onChange={(v) => nav({ type: v || undefined, page: 1 })} options={types.map((t) => ({ value: t, label: t.replace(/_/g, ' ') }))} aria-label="Jenis" />
                </div>
                {notifications.data.length === 0 ? <Empty>Tidak ada notifikasi.</Empty> : (
                    <ul className="divide-y">
                        {notifications.data.map((n) => (
                            <li key={n.id}>
                                <button onClick={() => router.post(`/notifications/${n.id}/read`, { go: n.link ? 1 : 0 })} className={cn('hover:bg-muted/40 flex w-full items-start gap-3 px-4 py-3 text-left', !n.read_at && 'bg-primary/[0.03]')}>
                                    <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', n.read_at ? 'bg-transparent' : 'bg-primary')} />
                                    <span className="min-w-0 flex-1">
                                        <span className="flex flex-wrap items-center gap-2"><Status tone={sev[n.severity] ?? 'info'} label={n.type.replace(/_/g, ' ')} /><span className={cn('text-sm', !n.read_at && 'font-semibold')}>{n.title}</span></span>
                                        {n.body && <span className="text-muted-foreground mt-0.5 block text-xs">{n.body}</span>}
                                    </span>
                                    <span className="text-muted-foreground shrink-0 text-xs">{dateTime(n.created_at)}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination page={notifications} />
            </Panel>
        </Page>
    );
}
