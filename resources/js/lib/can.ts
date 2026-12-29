/** Cermin permission matrix backend; hanya untuk menyembunyikan menu/tombol. Otorisasi sebenarnya di server. */
export function can(perms: string[], permission: string) {
    if (perms.includes('*') || perms.includes(permission)) return true;
    return perms.some((p) => p.endsWith('.*') && permission.startsWith(p.slice(0, -1)));
}

import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export function useCan() {
    const perms = usePage<SharedData>().props.auth.permissions ?? [];
    return (permission: string) => can(perms, permission);
}
