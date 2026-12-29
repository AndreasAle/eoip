import { DataTable, Field, fieldClass, Kpi, Note, Page, Panel, Status } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { bytes, dateTime, num } from '@/lib/format';
import { useForm } from '@inertiajs/react';

interface Props {
    settings: { key: string; value: string; description: string | null }[];
    channels: { channel: string; is_configured: boolean; is_enabled: boolean }[];
    health: { database: string; db_size: number | null; queue: string; php: string; laravel: string; imports_failed_7d: number; workflows_failed_7d: number; last_daily_run: string | null; sources: { code: string; name: string; type: string; is_active: boolean; is_simulated: boolean; last_status: string | null; last_run_at: string | null }[]; staging_rows: number; audit_rows: number };
}

export default function Settings({ settings, channels, health }: Props) {
    const form = useForm({ settings: Object.fromEntries(settings.map((s) => [s.key, s.value])) });
    return (
        <Page title="System Settings & Monitoring" subtitle="Parameter sistem, status kanal notifikasi, dan kesehatan aplikasi">
            <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-6">
                <Kpi label="Database" value={health.database} hint={health.db_size ? bytes(health.db_size) : undefined} />
                <Kpi label="Queue" value={health.queue} hint={health.queue === 'sync' ? 'job dijalankan langsung' : undefined} />
                <Kpi label="Impor gagal (7 hari)" value={health.imports_failed_7d} tone={health.imports_failed_7d ? 'bad' : 'ok'} />
                <Kpi label="Workflow gagal (7 hari)" value={health.workflows_failed_7d} tone={health.workflows_failed_7d ? 'bad' : 'ok'} />
                <Kpi label="Scheduler harian terakhir" value={health.last_daily_run ? dateTime(health.last_daily_run) : 'Belum pernah'} tone={health.last_daily_run ? 'neutral' : 'warn'} />
                <Kpi label="Baris staging / audit" value={`${num(health.staging_rows)} / ${num(health.audit_rows)}`} hint={`PHP ${health.php} · Laravel ${health.laravel}`} />
            </div>
            <div className="grid gap-4 xl:grid-cols-2">
                <Panel title="Parameter sistem" description="Perubahan dicatat di audit log">
                    <form className="grid gap-3" onSubmit={(e) => (e.preventDefault(), form.put('/admin/settings', { preserveScroll: true }))}>
                        {settings.map((s) => (
                            <Field key={s.key} label={<span className="font-mono">{s.key}</span>} hint={s.description} error={form.errors[`settings.${s.key}` as never]}>
                                <input type="number" className={fieldClass} value={form.data.settings[s.key]} onChange={(e) => form.setData('settings', { ...form.data.settings, [s.key]: e.target.value })} />
                            </Field>
                        ))}
                        <Button type="submit" disabled={form.processing || !form.isDirty} className="justify-self-start">Simpan pengaturan</Button>
                    </form>
                </Panel>
                <div className="grid content-start gap-4">
                    <Panel title="Kanal notifikasi" bodyClass="p-0">
                        <DataTable dense rows={channels} columns={[{ key: 'channel', label: 'Kanal' }, { key: 'is_configured', label: 'Konfigurasi', render: (c) => <Status tone={c.is_configured ? 'ok' : 'muted'} label={c.is_configured ? 'Terkonfigurasi' : 'Belum dikonfigurasi'} /> }, { key: 'is_enabled', label: 'Aktif', render: (c) => (c.is_enabled ? 'Ya' : 'Tidak') }]} />
                        <div className="p-3"><Note>Email dan WhatsApp tersedia sebagai adapter (antarmuka pengirim) tanpa kredensial. Mengaktifkannya membutuhkan konfigurasi SMTP / penyedia WhatsApp Business milik perusahaan.</Note></div>
                    </Panel>
                    <Panel title="Status konektor" bodyClass="p-0">
                        <DataTable dense rows={health.sources} columns={[{ key: 'code', label: 'Sumber', render: (s) => <span>{s.code}<span className="text-muted-foreground block text-xs">{s.name}</span></span> }, { key: 'type', label: 'Jenis', render: (s) => <span>{s.type}{s.is_simulated ? ' (simulasi)' : ''}</span> }, { key: 'last_status', label: 'Status', render: (s) => (!s.is_active ? <Status tone="muted" label="Nonaktif" /> : s.last_status ? <Status value={s.last_status} /> : '–') }, { key: 'last_run_at', label: 'Terakhir', render: (s) => dateTime(s.last_run_at) }]} />
                    </Panel>
                </div>
            </div>
        </Page>
    );
}
