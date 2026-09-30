import { Head, usePage } from '@inertiajs/react';
import { SearchX, ServerCrash, ShieldAlert, Wrench } from 'lucide-react';
import Button from '../Components/Button';
import AdminLayout from '../Layouts/AdminLayout';
import { useT } from '../lib/i18n';

const ICONS = { 403: ShieldAlert, 404: SearchX, 500: ServerCrash, 503: Wrench };

// English fallbacks for the rare case the page renders before the translations prop exists.
const FALLBACK = {
    403: ['Access denied', 'Your role does not allow this page or action.'],
    404: ['Page not found', 'This page does not exist or was removed.'],
    500: ['Something went wrong', 'The error was logged. Please try again in a moment.'],
    503: ['Down for maintenance', 'The system is being updated. Please try again shortly.'],
};

export default function ErrorPage({ status }) {
    const t = useT();
    const { auth } = usePage().props;
    const code = ICONS[status] ? status : 500;
    const Icon = ICONS[code];
    const [fallbackTitle, fallbackMessage] = FALLBACK[code];
    const loggedIn = Boolean(auth?.user);
    const title = t(`ui.errors.${code}.title`, {}, fallbackTitle);

    const card = (
        <section className="card" style={{ maxWidth: 560, margin: '24px auto' }}>
            <Head title={title} />
            <div className="empty" style={{ padding: '44px 24px', textAlign: 'center' }}>
                <Icon size={20} strokeWidth={1.6} />
                <h1 style={{ fontSize: 20, fontWeight: 600, color: 'var(--ink)', margin: '6px 0 0' }}>{title}</h1>
                <p className="page-sub" style={{ margin: 0 }}>
                    {t(`ui.errors.${code}.message`, {}, fallbackMessage)}
                </p>
                <div style={{ marginTop: 12 }}>
                    <Button variant="primary" href={loggedIn ? '/admin' : '/admin/login'}>
                        {loggedIn ? t('ui.errors.home', {}, 'Back to dashboard') : t('ui.errors.login', {}, 'Go to log in')}
                    </Button>
                </div>
            </div>
        </section>
    );

    return loggedIn ? card : <div className="auth-page">{card}</div>;
}

ErrorPage.layout = (page) => (page.props.auth?.user ? <AdminLayout>{page}</AdminLayout> : page);
