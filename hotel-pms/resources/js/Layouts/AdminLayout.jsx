import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    BedDouble,
    CalendarDays,
    CalendarX,
    ChevronDown,
    Coffee,
    DoorOpen,
    ChartGantt,
    History,
    Hotel,
    Landmark,
    LayoutDashboard,
    NotebookTabs,
    PanelLeft,
    Percent,
    ReceiptText,
    Settings,
    SlidersHorizontal,
    SunSnow,
    Tags,
    UserRound,
    Users,
    Wallet,
    Wrench,
} from 'lucide-react';
import { Fragment, useEffect, useState } from 'react';
import { useT } from '../lib/i18n';
import { useCan } from '../lib/permissions';
import { NotificationsMenu, ProfileMenu, useDrawer } from './chrome';

// Global admin shell. `permission` is an App\Enums\Permission value: the server enforces it on
// every route; here it only hides links the user cannot open. `landing` is where the link goes
// when it differs from the section prefix used to mark it active.
// A group (`children`) is shown when at least one child is.
const NAV_ITEMS = [
    { key: 'dashboard', href: '/admin', icon: LayoutDashboard, exact: true },
    { key: 'bookings', href: '/admin/bookings', icon: NotebookTabs, permission: 'bookings.view' },
    { key: 'room_chart', href: '/admin/room-chart', icon: ChartGantt, permission: 'bookings.view' },
    { key: 'calendar', href: '/admin/calendar', icon: CalendarDays, permission: 'calendar.view' },
    { key: 'guests', href: '/admin/guests', icon: UserRound, permission: 'bookings.view' },
    {
        key: 'setup',
        icon: SlidersHorizontal,
        children: [
            { key: 'room_types', href: '/admin/room-types', icon: BedDouble, permission: 'room_types.manage' },
            { key: 'rooms', href: '/admin/rooms', icon: DoorOpen, permission: 'rooms.manage' },
            { key: 'room_blocks', href: '/admin/room-blocks', icon: Wrench, permission: 'rooms.manage' },
            { key: 'rate_plans', href: '/admin/rate-plans', icon: Tags, permission: 'rate_plans.manage' },
            { key: 'seasons', href: '/admin/seasons', icon: SunSnow, permission: 'rates.manage' },
            { key: 'cancellation_policies', href: '/admin/cancellation-policies', icon: CalendarX, permission: 'rate_plans.manage' },
            { key: 'extras', href: '/admin/extras', icon: Coffee, permission: 'rate_plans.manage' },
            { key: 'taxes', href: '/admin/taxes', icon: Percent, permission: 'taxes.manage' },
            { key: 'payment_methods', href: '/admin/payment-methods', icon: Wallet, permission: 'hotel_settings.manage' },
        ],
    },
    {
        key: 'reports',
        icon: BarChart3,
        children: [
            { key: 'end_of_day', href: '/admin/reports/end-of-day', icon: ReceiptText, permission: 'reports.view_daily_lists' },
            { key: 'ota_payouts', href: '/admin/reports/ota-payouts', icon: Landmark, permission: 'reports.view' },
        ],
    },
    { key: 'users', href: '/admin/users', icon: Users, permission: 'users.manage' },
    { key: 'hotel_settings', href: '/admin/settings', landing: '/admin/settings/hotel', icon: Settings, permission: 'hotel_settings.manage' },
    { key: 'activity_log', href: '/admin/activity-log', icon: History, permission: 'activity_log.view' },
];

const LINKS = NAV_ITEMS.flatMap((item) => item.children ?? [item]);

const isActive = (item, path) => (item.exact ? path === item.href : path === item.href || path.startsWith(`${item.href}/`));

function NavLink({ item, path, t }) {
    const active = isActive(item, path);

    return (
        <Link href={item.landing ?? item.href} className={`nav-item${active ? ' is-active' : ''}`} aria-current={active ? 'page' : undefined}>
            <item.icon size={16} strokeWidth={1.6} />
            <span>{t(`ui.nav.${item.key}`)}</span>
        </Link>
    );
}

// A group is open while one of its pages is shown and closed otherwise; the user can still
// open or close it by hand until the next page.
function NavGroup({ item, links, path, t }) {
    const hasActive = links.some((link) => isActive(link, path));
    const [open, setOpen] = useState(hasActive);

    useEffect(() => {
        setOpen(hasActive);
    }, [path, hasActive]);

    return (
        <div className="nav-group" data-open={open ? 'true' : 'false'}>
            <button type="button" className="nav-item nav-group-head" aria-expanded={open} onClick={() => setOpen((v) => !v)}>
                <item.icon size={16} strokeWidth={1.6} />
                <span>{t(`ui.nav.${item.key}`)}</span>
                <ChevronDown className="chev" size={14} strokeWidth={1.8} />
            </button>
            <div className="nav-children">
                {links.map((link) => (
                    <NavLink key={link.key} item={link} path={path} t={t} />
                ))}
            </div>
        </div>
    );
}

function breadcrumbs(t, item, path) {
    const crumbs = [{ label: t('ui.crumbs.home'), href: '/admin' }];

    if (!item || item.key === 'dashboard') {
        return [{ label: t('ui.nav.dashboard') }];
    }

    const landing = item.landing ?? item.href;
    crumbs.push({ label: t(`ui.nav.${item.key}`), href: landing });

    if (path !== landing && path !== item.href) {
        const sub = path.endsWith('/create') ? 'create' : path.endsWith('/edit') ? 'edit' : path.endsWith('/check-in') ? 'check_in' : path.endsWith('/bill') ? 'bill' : 'details';
        crumbs.push({ label: t(`ui.crumbs.${sub}`) });
    }

    crumbs[crumbs.length - 1] = { label: crumbs[crumbs.length - 1].label };

    return crumbs;
}

export default function AdminLayout({ children }) {
    const { props, url } = usePage();
    const { auth, hotel, app } = props;
    const t = useT();
    const can = useCan();
    const [collapsed, setCollapsed] = useState(false);
    const { open: drawerOpen, setOpen: setDrawerOpen } = useDrawer();

    const path = url.split('?')[0];
    const items = NAV_ITEMS.map((item) => (item.children ? { ...item, children: item.children.filter((child) => can(child.permission)) } : item)).filter((item) =>
        item.children ? item.children.length > 0 : can(item.permission),
    );
    const current = LINKS.find((item) => isActive(item, path));
    const crumbs = breadcrumbs(t, current, path);
    const appName = app?.name ?? 'Hotel PMS';
    const brandName = hotel?.name || appName;

    return (
        <div className="admin-shell" data-collapsed={collapsed ? 'true' : 'false'} data-drawer={drawerOpen ? 'open' : 'closed'}>
            {drawerOpen ? <div className="drawer-scrim" onClick={() => setDrawerOpen(false)} /> : null}
            <aside className="sidebar" id="app-sidebar">
                <div className="brand">
                    {hotel?.logo_url ? (
                        <img src={hotel.logo_url} alt="" className="brand-logo" />
                    ) : (
                        <span className="brand-mark" aria-hidden="true">
                            <Hotel size={18} strokeWidth={1.8} />
                        </span>
                    )}
                    <div className="brand-text">
                        <div className="brand-wordmark" title={brandName}>
                            {brandName}
                        </div>
                        <div className="brand-slogan">{hotel?.name ? appName : t('ui.app.tagline')}</div>
                    </div>
                </div>
                <nav className="nav" aria-label={t('ui.nav.label')}>
                    {items.map((item) =>
                        item.children ? (
                            <NavGroup key={item.key} item={item} links={item.children} path={path} t={t} />
                        ) : (
                            <NavLink key={item.key} item={item} path={path} t={t} />
                        ),
                    )}
                </nav>
                <div className="side-foot">
                    <div className="env-tag">
                        <span className="env-dot" />
                        {appName}
                    </div>
                    <div className="env-sub">
                        {app?.env === 'production'
                            ? t('ui.shell.copyright', { year: new Date().getFullYear(), name: brandName })
                            : t('ui.shell.environment', { env: app?.env ?? 'local' })}
                    </div>
                </div>
            </aside>
            <div className="main">
                <header className="topbar">
                    <div className="topbar-l">
                        <button
                            className="icon-btn"
                            type="button"
                            aria-label={t('ui.shell.toggle_sidebar')}
                            aria-expanded={drawerOpen}
                            aria-controls="app-sidebar"
                            onClick={() => {
                                // Same button, two effects: drawer below md, collapse above.
                                if (window.matchMedia('(max-width: 767.98px)').matches) {
                                    setDrawerOpen((v) => !v);
                                } else {
                                    setCollapsed((v) => !v);
                                }
                            }}
                        >
                            <PanelLeft size={18} strokeWidth={1.6} />
                        </button>
                        <nav className="crumbs" aria-label={t('ui.crumbs.label')}>
                            {crumbs.map((crumb, index) => (
                                <Fragment key={`${index}-${crumb.label}`}>
                                    {index > 0 ? <span className="crumb-sep">/</span> : null}
                                    {crumb.href ? (
                                        <Link href={crumb.href}>{crumb.label}</Link>
                                    ) : (
                                        <span className="crumb-now" aria-current="page">
                                            {crumb.label}
                                        </span>
                                    )}
                                </Fragment>
                            ))}
                        </nav>
                    </div>
                    <div className="topbar-r">
                        <NotificationsMenu />
                        <ProfileMenu user={auth?.user} />
                    </div>
                </header>
                <main className="page">{children}</main>
            </div>
        </div>
    );
}
