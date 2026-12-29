import { Confirm, DataTable, Page, Panel } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { dateTime } from '@/lib/format';
import { useCan } from '@/lib/can';
import { router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { type DatasetInfo } from './imports';

type T = { id: number; name: string; dataset: string; source_headers: string[]; mapping: Record<string, string>; times_used: number; updated_at: string; creator?: { name: string } };

export default function Templates({ templates, datasets }: { templates: T[]; datasets: Record<string, DatasetInfo> }) {
    const [del, setDel] = useState<T | null>(null);
    const manage = useCan()('sources.manage');
    return (
        <Page title="Mapping Templates" subtitle="Mapping kolom yang tersimpan. File dengan susunan header yang sama (tanda tangan header) otomatis memakai template ini.">
            <Panel bodyClass="p-0">
                <DataTable
                    rows={templates}
                    empty="Belum ada template. Centang “Simpan sebagai template” saat mapping impor."
                    columns={[
                        { key: 'name', label: 'Template', render: (t) => <span className="font-medium">{t.name}<span className="text-muted-foreground block text-xs font-normal">{datasets[t.dataset]?.label}</span></span> },
                        { key: 'mapping', label: 'Mapping', render: (t) => (
                            <ul className="text-xs">
                                {Object.entries(t.mapping).filter(([, h]) => h).map(([f, h]) => (
                                    <li key={f}><span className="text-muted-foreground">{h}</span> → {datasets[t.dataset]?.fields.find((x) => x.key === f)?.label ?? f}</li>
                                ))}
                            </ul>
                        ) },
                        { key: 'times_used', label: 'Dipakai', align: 'right', render: (t) => `${t.times_used}×` },
                        { key: 'creator', label: 'Dibuat', render: (t) => <span className="text-xs">{t.creator?.name ?? 'Sistem'}<span className="text-muted-foreground block">{dateTime(t.updated_at)}</span></span> },
                        ...(manage ? [{ key: 'a', label: '', render: (t: T) => <Button size="sm" variant="ghost" onClick={() => setDel(t)} aria-label="Hapus"><Trash2 className="size-3.5" /></Button> }] : []),
                    ]}
                />
            </Panel>
            <Confirm open={!!del} onOpenChange={(v) => !v && setDel(null)} destructive title={`Hapus template “${del?.name}”?`} description="Batch lama tetap menyimpan mapping-nya sendiri. File berikutnya akan dipetakan dengan saran otomatis." confirmLabel="Hapus" onConfirm={() => del && router.delete(`/mapping-templates/${del.id}`, { onFinish: () => setDel(null) })} />
        </Page>
    );
}
