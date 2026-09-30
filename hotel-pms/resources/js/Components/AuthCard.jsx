import { Head, usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck, Hotel, Info } from 'lucide-react';

const FLASH_TONES = {
    ok: { className: 'is-ok', Icon: CircleCheck, role: 'status' },
    info: { className: 'is-info', Icon: Info, role: 'status' },
    err: { className: 'is-err', Icon: CircleAlert, role: 'alert' },
};

/** Inline banner for the auth pages (they have no layout, so no toasts). */
export function AuthFlash({ tone = 'info', children }) {
    const { className, Icon, role } = FLASH_TONES[tone] ?? FLASH_TONES.info;

    return (
        <div className={`auth-flash ${className}`} role={role}>
            <Icon size={16} strokeWidth={1.8} />
            <span>{children}</span>
        </div>
    );
}

/**
 * Centered card for the guest pages (log in, forgot password, set password), branded with the
 * hotel's logo and name when one exists, else the app name. Shows the page's flash messages
 * (success / status / error) as banners.
 */
export default function AuthCard({ title, subtitle, children, footer }) {
    const { props, flash } = usePage();
    const hotel = props.hotel;
    const brandName = hotel?.name || props.app?.name || 'Hotel PMS';

    return (
        <div className="auth-page">
            <Head title={title} />
            <main className="card auth-card">
                <div className="auth-brand">
                    {hotel?.logo_url ? (
                        <img src={hotel.logo_url} alt="" className="login-logo" />
                    ) : (
                        <span className="brand-mark" aria-hidden="true">
                            <Hotel size={22} strokeWidth={1.8} />
                        </span>
                    )}
                    <div className="auth-name">{brandName}</div>
                    <h1 className="auth-title">{title}</h1>
                    {subtitle ? <p className="page-sub auth-sub">{subtitle}</p> : null}
                </div>
                {flash?.success ? <AuthFlash tone="ok">{flash.success}</AuthFlash> : null}
                {flash?.status ? <AuthFlash tone="info">{flash.status}</AuthFlash> : null}
                {flash?.error ? <AuthFlash tone="err">{flash.error}</AuthFlash> : null}
                {children}
                {footer ? <div className="auth-foot">{footer}</div> : null}
            </main>
        </div>
    );
}
