import { LucideIcon } from 'lucide-react';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: string;
    role_label: string;
    scope_label: string;
    avatar?: string;
    [key: string]: unknown;
}

export interface Auth {
    user: AuthUser;
    permissions: string[];
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    permission?: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface OrgOption {
    id: number;
    code: string;
    name: string;
    region_id?: number;
    area_id?: number;
}

export interface SharedData {
    name: string;
    company: string;
    companyNote: string;
    auth: Auth;
    unreadCount: number;
    org: { regions: OrgOption[]; areas: OrgOption[]; stores: OrgOption[]; latestDate: string } | null;
    flash: { success?: string | null; error?: string | null };
    [key: string]: unknown;
}

export type User = AuthUser;

export interface Filters {
    region_id: number | null;
    area_id: number | null;
    store_id: number | null;
    from: string;
    to: string;
    [key: string]: unknown;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}
