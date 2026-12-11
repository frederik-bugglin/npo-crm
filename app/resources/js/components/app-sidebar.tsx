import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    ArchiveIcon as Archive,
    SealCheckIcon as BadgeCheck,
    MoneyIcon as Banknote,
    BookOpenIcon as BookOpen,
    BuildingsIcon as Building2,
    CalendarDotsIcon as CalendarDays,
    CertificateIcon as FileCheck,
    FileTextIcon as FileText,
    GlobeIcon as Globe,
    HandHeartIcon as HeartHandshake,
    ClockCounterClockwiseIcon as History,
    HourglassIcon as Hourglass,
    SquaresFourIcon as LayoutGrid,
    ReceiptIcon as Receipt,
    PaperPlaneTiltIcon as Send,
    TagIcon as Tag,
    UploadSimpleIcon as Upload,
    UserCheckIcon as UserCheck,
    UserGearIcon as UserGear,
    UsersIcon as Users,
    UsersThreeIcon as UsersThree,
} from '@phosphor-icons/react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    {
        title: 'Übersicht',
        url: '/dashboard',
        icon: LayoutGrid,
    },
    {
        title: 'Kontakte',
        url: '/kontakte',
        icon: Users,
    },
    { title: 'Sitzungen', url: '/sitzungen', icon: UsersThree },
];

// Payments are for the treasurer and administration, not for read-only users.
const kasseNavItems: NavItem[] = [
    { title: 'Beiträge', url: '/beitraege', icon: Receipt },
    { title: 'Zahlungen', url: '/zahlungen', icon: Banknote },
    { title: 'Online-Spenden', url: '/online-spenden', icon: Globe },
    { title: 'Angaben prüfen', url: '/selbstpflege', icon: UserCheck },
    { title: 'Verdankungen', url: '/verdankungen', icon: HeartHandshake },
    { title: 'Bescheinigungen', url: '/bescheinigungen', icon: FileCheck },
    { title: 'Buchhaltung', url: '/buchhaltung', icon: BookOpen },
    { title: 'Versand', url: '/versand', icon: Send },
];

const footerNavItems: NavItem[] = [];

export function AppSidebar() {
    const { auth } = usePage<SharedData>().props;
    // Settings and the audit log are for administrators only.
    // Read-only roles still see the books.
    const buecher = [{ title: 'Buchhaltung', url: '/buchhaltung', icon: BookOpen }];
    const basis = auth.revisionBis ? buecher : auth.darf?.bearbeiten ? [...mainNavItems, ...kasseNavItems] : [...mainNavItems, ...buecher];
    const eintraege = auth.darf?.verwalten
        ? [
              ...basis,
              { title: 'Mitgliedschaftsarten', url: '/mitgliedschaftstypen', icon: BadgeCheck },
              { title: 'Stammdaten', url: '/stammdaten', icon: Tag },
              { title: 'Daten importieren', url: '/umzug', icon: Upload },
              { title: 'Organisation', url: '/organisation', icon: Building2 },
              { title: 'Benutzer', url: '/benutzer', icon: UserGear },
              { title: 'Jahreskalender', url: '/jahreskalender', icon: CalendarDays },
              { title: 'Vorlagen', url: '/vorlagen', icon: FileText },
              { title: 'Protokoll', url: '/protokoll', icon: History },
              { title: 'Aufbewahrung', url: '/aufbewahrung', icon: Hourglass },
              ...(auth.darf.sichern ? [{ title: 'Sicherungen', url: '/sicherungen', icon: Archive }] : []),
          ]
        : basis;

    return (
        <Sidebar collapsible="icon" variant="inset">
            {/* One landmark for logo and menu, so screen reader users can jump to the navigation. */}
            <nav aria-label="Hauptnavigation" className="flex min-h-0 flex-1 flex-col">
                <SidebarHeader>
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton size="lg" asChild>
                                <Link href="/dashboard" prefetch>
                                    <AppLogo />
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarHeader>

                <SidebarContent>
                    <NavMain items={eintraege} />
                </SidebarContent>
            </nav>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <div role="region" aria-label="Benutzerkonto">
                    <NavUser />
                </div>
            </SidebarFooter>
        </Sidebar>
    );
}
