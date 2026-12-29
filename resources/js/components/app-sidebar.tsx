import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { can } from '@/lib/can';
import { type NavGroup, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    BarChart3,
    Bell,
    Boxes,
    Building2,
    CalendarClock,
    ClipboardCheck,
    Database,
    FileSpreadsheet,
    FileStack,
    GitBranch,
    History,
    LayoutDashboard,
    ListChecks,
    ScrollText,
    Settings,
    ShieldCheck,
    Sliders,
    Stamp,
    TableProperties,
    TriangleAlert,
    Upload,
    Users,
    Workflow,
} from 'lucide-react';

export const navGroups: NavGroup[] = [
    {
        title: 'Overview',
        items: [
            { title: 'Executive Dashboard', url: '/dashboard', icon: LayoutDashboard, permission: 'dashboard.view' },
            { title: 'Operational Overview', url: '/operations-overview', icon: Activity, permission: 'dashboard.view' },
        ],
    },
    {
        title: 'Business Operations',
        items: [
            { title: 'Sales Performance', url: '/sales', icon: BarChart3, permission: 'sales.view' },
            { title: 'Inventory Intelligence', url: '/inventory', icon: Boxes, permission: 'inventory.view' },
            { title: 'Workforce Monitoring', url: '/workforce', icon: Users, permission: 'workforce.view' },
            { title: 'Operational Control', url: '/operations/findings', icon: ClipboardCheck, permission: 'operations.view' },
        ],
    },
    {
        title: 'Data Management',
        items: [
            { title: 'Data Sources', url: '/data-sources', icon: Database, permission: 'imports.manage' },
            { title: 'Import Center', url: '/imports', icon: Upload, permission: 'imports.manage' },
            { title: 'Mapping Templates', url: '/mapping-templates', icon: TableProperties, permission: 'imports.manage' },
            { title: 'Data Quality', url: '/data-quality', icon: ShieldCheck, permission: 'imports.manage' },
            { title: 'Master Data', url: '/master-data', icon: FileStack, permission: 'masterdata.view' },
        ],
    },
    {
        title: 'Automation',
        items: [
            { title: 'Workflows', url: '/workflows', icon: Workflow, permission: 'workflows.view' },
            { title: 'Execution History', url: '/workflow-runs', icon: History, permission: 'workflows.view' },
            { title: 'Automation Alerts', url: '/automation-alerts', icon: TriangleAlert, permission: 'dashboard.view' },
        ],
    },
    {
        title: 'Reporting',
        items: [
            { title: 'Report Center', url: '/reports', icon: FileSpreadsheet, permission: 'reports.view' },
            { title: 'Generated Reports', url: '/reports/history', icon: ListChecks, permission: 'reports.view' },
            { title: 'Scheduled Reports', url: '/report-schedules', icon: CalendarClock, permission: 'reports.generate' },
            { title: 'Approvals', url: '/approvals', icon: Stamp, permission: 'reports.view' },
        ],
    },
    {
        title: 'Administration',
        items: [
            { title: 'Notifications', url: '/notifications', icon: Bell },
            { title: 'Users & Roles', url: '/admin/users', icon: Sliders, permission: 'admin.users' },
            { title: 'Organization Structure', url: '/admin/organization', icon: Building2, permission: 'masterdata.view' },
            { title: 'Audit Logs', url: '/admin/audit-logs', icon: ScrollText, permission: 'audit.view' },
            { title: 'System Settings', url: '/admin/settings', icon: Settings, permission: 'admin.settings' },
        ],
    },
];

function isActive(current: string, url: string) {
    const path = current.split('?')[0];
    if (url === '/reports') return path === '/reports';
    return path === url || path.startsWith(url + '/') || (url === '/workflows' && path === '/workflows');
}

export function AppSidebar() {
    const page = usePage<SharedData>();
    const perms = page.props.auth.permissions;
    const unread = page.props.unreadCount;

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="border-sidebar-border border-b">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild className="hover:bg-transparent">
                            <Link href="/dashboard" prefetch>
                                <div className="bg-sidebar-primary flex aspect-square size-8 items-center justify-center rounded text-[11px] font-bold tracking-tight text-white">
                                    <GitBranch className="size-4" />
                                </div>
                                <div className="grid flex-1 text-left leading-tight">
                                    <span className="truncate text-sm font-semibold text-white">EOIP</span>
                                    <span className="truncate text-[11px]">Sentra Ritel Nusantara</span>
                                </div>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="gap-0 py-1">
                {navGroups.map((g) => {
                    const items = g.items.filter((i) => !i.permission || can(perms, i.permission));
                    if (!items.length) return null;
                    return (
                        <SidebarGroup key={g.title} className="py-1">
                            <SidebarGroupLabel className="text-sidebar-foreground/60 h-7 text-[11px] font-semibold">{g.title}</SidebarGroupLabel>
                            <SidebarMenu className="gap-0">
                                {items.map((item) => (
                                    <SidebarMenuItem key={item.url}>
                                        <SidebarMenuButton
                                            asChild
                                            size="sm"
                                            isActive={isActive(page.url, item.url)}
                                            tooltip={item.title}
                                            className="data-[active=true]:bg-sidebar-accent data-[active=true]:text-white data-[active=true]:shadow-[inset_2px_0_0_var(--sidebar-primary)]"
                                        >
                                            <Link href={item.url} prefetch>
                                                {item.icon && <item.icon />}
                                                <span>{item.title}</span>
                                                {item.url === '/notifications' && unread > 0 && (
                                                    <span className="bg-sidebar-primary ml-auto rounded px-1.5 text-[10px] font-semibold text-white">{unread}</span>
                                                )}
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                ))}
                            </SidebarMenu>
                        </SidebarGroup>
                    );
                })}
            </SidebarContent>

            <SidebarFooter className="border-sidebar-border border-t">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
