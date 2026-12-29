import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useModules } from '@/hooks/use-modules';
import { useTranslation } from '@/hooks/use-translation';
import { isNavItemActive } from '@/lib/utils';
import { dashboard } from '@/routes';
import { type NavItem } from '@/types';
import { usePage } from '@inertiajs/react';
import { AlarmClock, BellRing, BookOpen, Folder, LayoutGrid, Users, UserPlus, Star, Calendar, CalendarClock, CalendarDays, CalendarHeart, Contact, Receipt, MapPin, FileText, Settings, FileSpreadsheet, Award, Mail, ClipboardList, Home, UserCircle, UserCheck, GraduationCap, Key, Search, Layout, Image, Briefcase, Users2, TrendingUp, Megaphone, CreditCard, Car, Armchair, History, ShieldCheck, HandHeart, DatabaseZap, MessageSquare, Gift, Images, DoorOpen, Tv, Blocks } from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

const memberNavItems: NavItem[] = [
    {
        groupTitle: 'Member Portal',
        title: 'My Dashboard',
        href: '/member/dashboard',
        icon: Home,
    },
    {
        title: 'My Invoices',
        href: '/member/invoices',
        module: 'invoices',
        icon: Receipt,
    },
    {
        title: 'My Statements',
        href: '/member/statements',
        module: 'statements',
        icon: FileText,
    },
    {
        title: 'Payment Methods',
        href: '/member/payment-methods',
        module: 'invoices',
        icon: CreditCard,
    },
    {
        title: 'My Pledges',
        href: '/member/pledges',
        module: 'fundraising',
        icon: HandHeart,
    },
    {
        title: 'My Students',
        href: '/member/students',
        module: 'school',
        icon: GraduationCap,
    },
    {
        title: 'My Yahrzeits',
        href: '/member/yahrzeits',
        module: 'yahrzeits',
        icon: Star,
    },
    {
        title: 'My Dates',
        href: '/member/my-dates',
        module: 'personal_dates',
        icon: CalendarHeart,
    },
    {
        title: 'My Events',
        href: '/member/events',
        module: 'events',
        icon: CalendarDays,
    },
    {
        title: 'High Holy Day Seats',
        href: '/member/seating',
        module: 'seating',
        icon: Armchair,
    },
    {
        title: 'Sign-ups',
        href: '/member/sign-ups',
        module: 'forms',
        icon: ClipboardList,
    },
    {
        title: 'Purim Baskets',
        href: '/member/purim-baskets',
        module: 'purim_baskets',
        icon: Gift,
    },
    {
        title: 'Book a Room or Item',
        href: '/member/bookings',
        module: 'bookings',
        icon: DoorOpen,
    },
    {
        title: 'Ride Sharing',
        href: '/member/rides',
        module: 'rides',
        icon: Car,
    },
    {
        title: 'Member Directory',
        href: '/member/directory',
        module: 'member_directory',
        icon: Contact,
    },
    {
        title: 'Photo Albums',
        href: '/photo-albums',
        module: 'photo_albums',
        icon: Images,
    },
    {
        title: 'My Committees',
        href: '/member/committees',
        module: 'leadership',
        icon: Users2,
    },
    {
        title: 'My Boards',
        href: '/member/boards',
        module: 'leadership',
        icon: Briefcase,
    },
    {
        title: 'My Information',
        href: '/member/profile',
        icon: UserCircle,
    },
];

const adminNavItems: NavItem[] = [
    {
        groupTitle: 'Shul Administration',
        title: 'Users',
        href: '/admin/users',
        permission: 'users',
        icon: Users,
    },
    {
        title: 'Members',
        href: '/admin/members',
        permission: 'members',
        icon: UserPlus,
    },
    {
        title: 'Member Directory',
        href: '/admin/member-directory',
        module: 'member_directory',
        permission: 'members',
        icon: Contact,
    },
    {
        title: 'Membership Tiers',
        href: '/admin/membership-tiers',
        module: 'membership',
        permission: 'members',
        icon: Award,
    },
    {
        title: 'Invoices',
        href: '/admin/invoices',
        module: 'invoices',
        permission: 'finance',
        icon: Receipt,
    },
    {
        title: 'Invoice Reminders',
        href: '/admin/invoice-reminders',
        module: 'invoices',
        permission: 'finance',
        icon: BellRing,
    },
    {
        title: 'Statements',
        href: '/admin/statements',
        module: 'statements',
        permission: 'finance',
        icon: FileText,
    },
    {
        title: 'Autopay',
        href: '/admin/autopay',
        module: 'invoices',
        permission: 'finance',
        icon: CalendarClock,
    },
    {
        title: 'Fundraising',
        href: '/admin/fundraising',
        module: 'fundraising',
        permission: 'fundraising',
        icon: HandHeart,
    },
    {
        title: 'Purim Baskets',
        href: '/admin/purim-baskets',
        module: 'purim_baskets',
        permission: 'fundraising',
        icon: Gift,
    },
    {
        title: 'Notes & Tasks',
        href: '/admin/notes',
        module: 'notes',
        permission: 'notes',
        icon: BookOpen,
    },
    {
        title: 'Calendars',
        href: '/admin/calendars',
        module: 'events',
        permission: 'events',
        icon: Calendar,
    },
    {
        title: 'Events',
        href: '/admin/events',
        module: 'events',
        permission: 'events',
        icon: CalendarDays,
    },
    {
        title: 'Service Schedule',
        href: '/admin/service-schedule',
        module: 'service_schedule',
        permission: 'events',
        icon: AlarmClock,
    },
    {
        title: 'Bookings',
        href: '/admin/bookings',
        module: 'bookings',
        permission: 'events',
        icon: DoorOpen,
    },
    {
        title: 'Yahrzeits',
        href: '/admin/yahrzeits',
        module: 'yahrzeits',
        permission: 'yahrzeits',
        icon: Star,
    },
    {
        title: 'Yahrzeit Reminders',
        href: '/admin/yahrzeit-reminders',
        module: 'yahrzeits',
        permission: 'yahrzeits',
        icon: BellRing,
    },
    {
        title: 'High Holy Day Seating',
        href: '/admin/seating-seasons',
        module: 'seating',
        permission: 'seating',
        icon: Armchair,
    },
    {
        title: 'Ride Sharing',
        href: '/member/rides',
        module: 'rides',
        permission: 'members',
        icon: Car,
    },
    {
        title: 'Email Campaigns',
        href: '/admin/campaigns',
        module: 'campaigns',
        permission: 'campaigns',
        icon: Mail,
    },
    {
        title: 'Text Messages',
        href: '/admin/text-messages',
        module: 'texts',
        permission: 'texts',
        icon: MessageSquare,
    },
    {
        title: 'Custom Forms',
        href: '/admin/forms',
        module: 'forms',
        permission: 'forms',
        icon: ClipboardList,
    },
    {
        title: 'Gabbai Dashboard',
        href: '/admin/gabbai',
        module: 'gabbai',
        permission: 'gabbai',
        icon: UserCheck,
    },
];

const leadershipNavItems: NavItem[] = [
    {
        groupTitle: 'Leadership Management',
        title: 'Leadership Dashboard',
        href: '/admin/leadership',
        module: 'leadership',
        permission: 'leadership',
        icon: TrendingUp,
    },
    {
        title: 'Committees',
        href: '/admin/committees',
        module: 'leadership',
        permission: 'leadership',
        icon: Users2,
    },
    {
        title: 'Boards',
        href: '/admin/boards',
        module: 'leadership',
        permission: 'leadership',
        icon: Briefcase,
    },
];

const cemeteryNavItems: NavItem[] = [
    {
        groupTitle: 'Cemetery Management',
        title: 'Gravesites',
        href: '/admin/gravesites',
        module: 'cemetery',
        permission: 'cemetery',
        icon: MapPin,
    },
    {
        title: 'Deeds',
        href: '/admin/deeds',
        module: 'cemetery',
        permission: 'cemetery',
        icon: FileText,
    },
    {
        title: 'Interments',
        href: '/admin/interments',
        module: 'cemetery',
        permission: 'cemetery',
        icon: Users,
    },
];

const schoolNavItems: NavItem[] = [
    {
        groupTitle: 'School Management',
        title: 'School Dashboard',
        href: '/admin/school',
        module: 'school',
        permission: 'school',
        icon: LayoutGrid,
    },
    {
        title: 'Tuition Tiers',
        href: '/admin/school-tuition-tiers',
        module: 'school',
        permission: 'tuition',
        icon: Award,
    },
    {
        title: 'Attendance',
        href: '/admin/school/attendance',
        module: 'school',
        permission: 'school',
        icon: UserCheck,
    },
    {
        title: 'Classes',
        href: '/admin/school/class-definitions',
        module: 'school',
        permission: 'school',
        icon: BookOpen,
    },
    {
        title: 'Gradebook',
        href: '/admin/school/gradebook',
        module: 'school',
        permission: 'school',
        icon: ClipboardList,
    },
    {
        title: 'Exams',
        href: '/admin/school/exams',
        module: 'school',
        permission: 'school',
        icon: Calendar,
    },
    {
        title: 'Parents',
        href: '/admin/school/parents',
        module: 'school',
        permission: 'school',
        icon: Users,
    },
    {
        title: 'Students',
        href: '/admin/school/students',
        module: 'school',
        permission: 'school',
        icon: UserPlus,
    },
    {
        title: 'Subjects',
        href: '/admin/school/subjects',
        module: 'school',
        permission: 'school',
        icon: BookOpen,
    },
    {
        title: 'Teachers',
        href: '/admin/school/teachers',
        module: 'school',
        permission: 'school',
        icon: UserCheck,
    },
];

const systemNavItems: NavItem[] = [
    {
        groupTitle: 'System',
        title: 'Banners',
        href: '/admin/banners',
        module: 'banners',
        permission: 'banners',
        icon: Megaphone,
    },
    {
        title: 'Lobby Display',
        href: '/admin/lobby-display',
        module: 'lobby_display',
        permission: 'settings',
        icon: Tv,
    },
    {
        title: 'Reports',
        href: '/admin/reports',
        module: 'reports',
        permission: 'reports',
        icon: FileSpreadsheet,
    },
    {
        title: 'General Settings',
        href: '/admin/settings',
        permission: 'settings',
        icon: Settings,
    },
    {
        title: 'Modules',
        href: '/admin/modules',
        permission: 'settings',
        icon: Blocks,
    },
    {
        title: 'Membership Billing',
        href: '/admin/settings/membership-billing',
        module: 'membership',
        permission: 'finance',
        icon: CreditCard,
    },
    {
        title: 'Chart of Accounts',
        href: '/admin/chart-of-accounts',
        module: 'accounting',
        permission: 'finance',
        icon: FileSpreadsheet,
    },
    {
        title: 'GL Batches',
        href: '/admin/gl-batch',
        module: 'accounting',
        permission: 'finance',
        icon: FileSpreadsheet,
    },
    {
        title: 'Audit Log',
        href: '/admin/audit-log',
        permission: 'audit',
        icon: History,
    },
    {
        title: 'Role Report',
        href: '/admin/role-report',
        permission: 'audit',
        icon: ShieldCheck,
    },
    {
        title: 'Data Migration',
        href: '/admin/data-migration',
        module: 'data_migration',
        permission: 'settings',
        icon: DatabaseZap,
    },
    {
        title: 'API Tokens',
        href: '/admin/api-tokens',
        permission: 'settings',
        icon: Key,
    },
    {
        title: 'Email Settings',
        href: '/admin/email-settings',
        permission: 'settings',
        icon: Mail,
    },
    {
        title: 'Email Templates',
        href: '/admin/templates',
        module: 'campaigns',
        permission: 'campaigns',
        icon: FileText,
    },
    {
        title: 'PDF Templates',
        href: '/admin/pdf-templates',
        module: 'pdf_templates',
        permission: 'settings',
        icon: FileText,
    },
];

const contentNavItems: NavItem[] = [
    {
        groupTitle: 'Content Management',
        title: 'Pages',
        href: '/admin/html-pages',
        module: 'website',
        permission: 'content',
        icon: FileText,
    },
    {
        title: 'Templates',
        href: '/admin/html-templates',
        module: 'website',
        permission: 'content',
        icon: Layout,
    },
    {
        title: 'Assets',
        href: '/admin/html-assets',
        module: 'website',
        permission: 'content',
        icon: Image,
    },
    {
        title: 'Photo Albums',
        href: '/admin/photo-albums',
        module: 'photo_albums',
        permission: 'content',
        icon: Images,
    },
];

const adminSections = [
    { id: 'administration', items: adminNavItems },
    { id: 'leadership', items: leadershipNavItems },
    { id: 'school', items: schoolNavItems },
    { id: 'cemetery', items: cemeteryNavItems },
    { id: 'content', items: contentNavItems },
    { id: 'system', items: systemNavItems },
];

// Filter a section's items, keeping its heading when the first item is hidden.
function visibleItems(items: NavItem[], isVisible: (item: NavItem) => boolean): NavItem[] {
    const visible = items.filter(isVisible);
    if (visible.length === 0 || visible[0].groupTitle) return visible;
    return [{ ...visible[0], groupTitle: items[0]?.groupTitle }, ...visible.slice(1)];
}

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/parkerfly38/shulnet-php',
        icon: Folder,
    },
    {
        title: 'Documentation',
        href: '/user-docs/index.html',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const page = usePage();
    const { t } = useTranslation();
    const { isModuleOn } = useModules();
    const { auth, viewSwitch, version } = page.props as any;
    const user = auth.user;
    // Feature areas from all of the user's roles; empty unless in the admin view.
    const permissions: string[] = user?.permissions ?? [];
    const can = (permission?: string) => !permission || permissions.includes(permission);

    const activeView: string = viewSwitch?.activeView ?? 'member';
    const showStaff = activeView === 'admin' && permissions.length > 0;
    const showMember = activeView === 'member' && (user?.is_member || Boolean(user?.member));
    const showSearch = can('members');
    const staffSections = [
        ...(can('members') ? [{ id: 'dashboard', items: mainNavItems }] : []),
        ...adminSections,
    ]
        .map((section) => ({ ...section, items: visibleItems(section.items, (item) => can(item.permission) && isModuleOn(item.module)) }))
        .filter((section) => section.items.length > 0);
    // The directory shows only while it is open, and only to current members.
    const memberItems = memberNavItems.filter((item) => isModuleOn(item.module) && (item.href !== '/member/directory' || user?.member?.can_view_directory));
    const visibleSections = [
        ...(showMember ? [{ id: 'member', items: memberItems }] : []),
        ...(showStaff ? staffSections : []),
    ];
    const activeSectionId = visibleSections.find((section) =>
        section.items.some((item) => isNavItemActive(page.url, item.href)),
    )?.id;
    const handleSearchClick = () => {
        window.dispatchEvent(new CustomEvent('open-search'));
    };

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <AppLogo />
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    {showStaff && showSearch && (
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                onClick={handleSearchClick}
                                tooltip={{
                                    children: (
                                        <div className="flex items-center gap-2">
                                            {t('Search')}
                                            <kbd className="pointer-events-none inline-flex h-5 select-none items-center gap-1 rounded border bg-muted px-1.5 font-mono text-[10px] font-medium text-muted-foreground opacity-100">
                                                <span className="text-xs">⌘K</span>
                                            </kbd>
                                        </div>
                                    ),
                                }}
                            >
                                <Search />
                                <span>{t('Search')}</span>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    )}
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {visibleSections.map((section) => (
                    <NavMain
                        key={`${activeSectionId ?? 'none'}-${section.id}`}
                        items={section.items}
                        isActiveSection={section.id === activeSectionId}
                    />
                ))}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
                <div className="px-2 py-1 text-xs text-muted-foreground">
                    v{version}
                </div>
            </SidebarFooter>
        </Sidebar>
    );
}
