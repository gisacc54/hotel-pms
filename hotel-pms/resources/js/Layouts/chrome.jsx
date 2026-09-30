import { router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck, LogOut, UserRound } from 'lucide-react';
import { useEffect, useState } from 'react';
import { initials } from '../lib/format';
import { useT } from '../lib/i18n';
import { usePopover } from '../lib/usePopover';

// Topbar chrome + hooks for the admin shell (AdminLayout). Flash toasts are wired globally in
// lib/flashToasts.js, so every page gets them without a hook.

export const NOTIF_ICON_CLASS = { green: 'ic-g', blue: 'ic-b', amber: 'ic-a', rose: 'ic-r' };

// Off-canvas sidebar state for small screens. The toggle also drives the desktop collapse; CSS
// decides which effect is visible at the current width (drawer below md, collapse above). Closes
// on Escape, on scrim tap (wired by the layout) and on any Inertia navigation, and locks body
// scroll while open.
export function useDrawer() {
    const [open, setOpen] = useState(false);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onKey = (e) => e.key === 'Escape' && setOpen(false);

        document.body.classList.add('is-drawer-open');
        document.addEventListener('keydown', onKey);

        const off = router.on('navigate', () => setOpen(false));

        return () => {
            document.body.classList.remove('is-drawer-open');
            document.removeEventListener('keydown', onKey);
            off();
        };
    }, [open]);

    return { open, setOpen };
}

// Enter/Space activate a menu item that is an <li>, like a button.
const activateOnKey = (action) => (e) => {
    if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        action();
    }
};

/** Bell + popover. `notifications` is a shared prop: [{ kind, title, sub?, href? }] (alerts arrive in M5/M6). */
export function NotificationsMenu() {
    const t = useT();
    const { notifications = [] } = usePage().props;
    const { open, setOpen, ref } = usePopover();

    return (
        <div className="pop-host" ref={ref}>
            <button
                className={`icon-btn${open ? ' is-open' : ''}`}
                type="button"
                aria-label={t('ui.shell.notifications')}
                aria-expanded={open}
                onClick={() => setOpen((v) => !v)}
            >
                <Bell size={16} strokeWidth={1.6} />
                {notifications.length > 0 ? <span className="dot" /> : null}
            </button>
            {open ? (
                <div className="pop">
                    <header className="pop-head">
                        <h3>{t('ui.shell.notifications')}</h3>
                        {notifications.length > 0 ? <span className="count-pill">{notifications.length}</span> : null}
                    </header>
                    <div className="pop-body">
                        {notifications.length === 0 ? (
                            <div style={{ padding: '28px 16px', textAlign: 'center', color: 'var(--ink-3)' }}>
                                <CheckCheck size={22} strokeWidth={1.6} style={{ marginBottom: 6 }} />
                                <div style={{ fontSize: 12.5 }}>{t('ui.shell.all_caught_up')}</div>
                            </div>
                        ) : (
                            <ul className="notif">
                                {notifications.map((n, i) => (
                                    <li
                                        key={n.id ?? i}
                                        className="unread"
                                        onClick={() => {
                                            setOpen(false);
                                            if (n.href) {
                                                router.visit(n.href);
                                            }
                                        }}
                                    >
                                        <span className={`notif-icon ${NOTIF_ICON_CLASS[n.kind] ?? 'ic-g'}`}>
                                            <Bell size={14} strokeWidth={1.7} />
                                        </span>
                                        <div>
                                            <div className="notif-t">{n.title}</div>
                                            {n.sub ? <div className="notif-s">{n.sub}</div> : null}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                    {notifications.length > 0 ? (
                        <footer className="pop-foot">
                            <span className="dim">{t('ui.shell.unread', { count: notifications.length })}</span>
                        </footer>
                    ) : null}
                </div>
            ) : null}
        </div>
    );
}

/** Avatar + account popover: name, roles, email, profile, log out. */
export function ProfileMenu({ user }) {
    const t = useT();
    const { open, setOpen, ref } = usePopover();
    const roles = (user?.roles ?? []).map((role) => role.label).join(', ');

    const go = (action) => {
        setOpen(false);
        action();
    };

    return (
        <div className="pop-host" ref={ref}>
            <button
                className={`avatar${open ? ' is-open' : ''}`}
                type="button"
                title={user?.name}
                aria-label={t('ui.shell.account_menu')}
                aria-haspopup="menu"
                aria-expanded={open}
                onClick={() => setOpen((v) => !v)}
            >
                <span>{initials(user?.name)}</span>
            </button>
            {open ? (
                <div className="pop pop-profile">
                    <div className="profile-card-pop">
                        <span className="avatar-lg">{initials(user?.name)}</span>
                        <div style={{ minWidth: 0 }}>
                            <div className="profile-name-pop">{user?.name}</div>
                            <div className="profile-role-pop">
                                <span className="profile-status-dot" />
                                {roles ? `${roles} · ` : ''}
                                {user?.email}
                            </div>
                        </div>
                    </div>
                    <ul className="pop-menu" role="menu">
                        <li
                            role="menuitem"
                            tabIndex={0}
                            onClick={() => go(() => router.visit('/admin/profile'))}
                            onKeyDown={activateOnKey(() => go(() => router.visit('/admin/profile')))}
                        >
                            <UserRound size={16} strokeWidth={1.7} /> {t('ui.shell.my_profile')}
                        </li>
                        <li className="sep" role="separator" aria-hidden="true" />
                        <li
                            className="danger"
                            role="menuitem"
                            tabIndex={0}
                            onClick={() => go(() => router.post('/admin/logout'))}
                            onKeyDown={activateOnKey(() => go(() => router.post('/admin/logout')))}
                        >
                            <LogOut size={16} strokeWidth={1.7} /> {t('ui.shell.log_out')}
                        </li>
                    </ul>
                </div>
            ) : null}
        </div>
    );
}
