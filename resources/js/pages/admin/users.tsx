import { DataTable, Field, fieldClass, Page, Pagination, Panel, Select, Status } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { dateTime } from '@/lib/format';
import { type Paginated } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';

type U = { id: number; name: string; email: string; role: string; region_id: number | null; area_id: number | null; store_id: number | null; is_active: boolean; last_login_at: string | null; region?: { name: string }; area?: { name: string }; store?: { code: string; name: string } };
type Role = { key: string; label: string; scope: string; permissions: string[] };
interface Props { users: Paginated<U>; roles: Role[]; filters: { q?: string; role?: string }; options: { regions: { id: number; code: string; name: string }[]; areas: { id: number; code: string; name: string; region_id: number }[]; stores: { id: number; code: string; name: string; area_id: number }[] } }

const scopeLabel: Record<string, string> = { all: 'Seluruh perusahaan', region: 'Satu regional', area: 'Satu area', store: 'Satu toko' };

export default function Users({ users, roles, filters, options }: Props) {
    const [edit, setEdit] = useState<U | 'new' | null>(null);
    const [q, setQ] = useState(filters.q ?? '');
    const [showMatrix, setShowMatrix] = useState(false);
    return (
        <Page title="Users & Roles" subtitle="Akun dibuat oleh administrator (tidak ada pendaftaran mandiri). Role menentukan izin; penempatan menentukan cakupan data." actions={<><Button variant="outline" onClick={() => setShowMatrix(!showMatrix)}>{showMatrix ? 'Sembunyikan' : 'Lihat'} matriks izin</Button><Button onClick={() => setEdit('new')}><Plus className="size-4" /> Akun baru</Button></>}>
            {showMatrix && (
                <Panel title="Matriks role & izin" bodyClass="p-0">
                    <DataTable dense rows={roles} columns={[{ key: 'label', label: 'Role', render: (r) => <b>{r.label}</b> }, { key: 'scope', label: 'Cakupan data', render: (r) => scopeLabel[r.scope] }, { key: 'permissions', label: 'Izin', render: (r) => <span className="font-mono text-[11px]">{r.permissions.join(', ')}</span> }]} />
                </Panel>
            )}
            <Panel bodyClass="p-0" actions={<div className="flex gap-2"><form onSubmit={(e) => (e.preventDefault(), router.get('/admin/users', { ...filters, q }, { preserveState: true }))}><input className={`${fieldClass} h-8 w-52`} placeholder="Cari nama / email…" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari" /></form><Select className="h-8 w-48" value={filters.role} placeholder="Semua role" onChange={(v) => router.get('/admin/users', { ...filters, q, role: v || undefined }, { preserveState: true })} options={roles.map((r) => ({ value: r.key, label: r.label }))} aria-label="Role" /></div>} title={`${users.total} akun`}>
                <DataTable
                    rows={users.data}
                    columns={[
                        { key: 'name', label: 'Nama', render: (u) => <span className="font-medium">{u.name}<span className="text-muted-foreground block text-xs font-normal">{u.email}</span></span> },
                        { key: 'role', label: 'Role', render: (u) => roles.find((r) => r.key === u.role)?.label ?? u.role },
                        { key: 'scope', label: 'Penempatan', render: (u) => u.store ? `${u.store.code} ${u.store.name}` : u.area?.name ?? u.region?.name ?? 'Seluruh perusahaan' },
                        { key: 'last_login_at', label: 'Login terakhir', render: (u) => dateTime(u.last_login_at) },
                        { key: 'is_active', label: 'Status', render: (u) => <Status label={u.is_active ? 'Aktif' : 'Nonaktif'} tone={u.is_active ? 'ok' : 'muted'} /> },
                        { key: 'a', label: '', render: (u) => <Button size="sm" variant="ghost" className="h-7" onClick={() => setEdit(u)} aria-label="Ubah"><Pencil className="size-3.5" /></Button> },
                    ]}
                />
                <Pagination page={users} />
            </Panel>
            {edit && <UserForm u={edit === 'new' ? null : edit} roles={roles} options={options} onClose={() => setEdit(null)} />}
        </Page>
    );
}

function UserForm({ u, roles, options, onClose }: { u: U | null; roles: Role[]; options: Props['options']; onClose: () => void }) {
    const form = useForm({ name: u?.name ?? '', email: u?.email ?? '', role: u?.role ?? 'store_manager', region_id: String(u?.region_id ?? ''), area_id: String(u?.area_id ?? ''), store_id: String(u?.store_id ?? ''), is_active: u?.is_active ?? true, password: '' });
    const scope = roles.find((r) => r.key === form.data.role)?.scope ?? 'all';
    const submit = () => {
        form.transform((d) => ({ ...d, region_id: scope === 'region' ? d.region_id : null, area_id: scope === 'area' ? d.area_id : null, store_id: scope === 'store' ? d.store_id : null }));
        u ? form.put(`/admin/users/${u.id}`, { onSuccess: onClose }) : form.post('/admin/users', { onSuccess: onClose });
    };
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent>
                <DialogHeader><DialogTitle>{u ? `Ubah ${u.name}` : 'Akun baru'}</DialogTitle></DialogHeader>
                <form id="usr" className="grid grid-cols-2 gap-3" onSubmit={(e) => (e.preventDefault(), submit())}>
                    <Field label="Nama *" error={form.errors.name} className="col-span-2"><input className={fieldClass} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                    <Field label="Email *" error={form.errors.email} className="col-span-2"><input type="email" className={fieldClass} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></Field>
                    <Field label="Role *" hint={`Cakupan: ${scopeLabel[scope]}`} className="col-span-2"><Select value={form.data.role} onChange={(v) => form.setData('role', v)} options={roles.map((r) => ({ value: r.key, label: r.label }))} /></Field>
                    {scope === 'region' && <Field label="Regional *" error={form.errors.region_id} className="col-span-2"><Select value={form.data.region_id} placeholder="— pilih —" onChange={(v) => form.setData('region_id', v)} options={options.regions.map((r) => ({ value: r.id, label: `${r.code} ${r.name}` }))} /></Field>}
                    {scope === 'area' && <Field label="Area *" error={form.errors.area_id} className="col-span-2"><Select value={form.data.area_id} placeholder="— pilih —" onChange={(v) => form.setData('area_id', v)} options={options.areas.map((r) => ({ value: r.id, label: `${r.code} ${r.name}` }))} /></Field>}
                    {scope === 'store' && <Field label="Toko *" error={form.errors.store_id} className="col-span-2"><Select value={form.data.store_id} placeholder="— pilih —" onChange={(v) => form.setData('store_id', v)} options={options.stores.map((r) => ({ value: r.id, label: `${r.code} ${r.name}` }))} /></Field>}
                    <Field label={u ? 'Kata sandi baru (opsional)' : 'Kata sandi awal *'} error={form.errors.password} className="col-span-2"><input type="password" autoComplete="new-password" className={fieldClass} value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} /></Field>
                    <label className="flex items-center gap-2 text-sm"><Checkbox checked={form.data.is_active} onCheckedChange={(v) => form.setData('is_active', v === true)} /> Aktif (dapat login)</label>
                </form>
                <DialogFooter><Button variant="outline" onClick={onClose}>Batal</Button><Button type="submit" form="usr" disabled={form.processing}>Simpan</Button></DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
