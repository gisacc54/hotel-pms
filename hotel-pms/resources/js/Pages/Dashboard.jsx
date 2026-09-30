import { Head, Link, usePage } from '@inertiajs/react';
import { BedDouble, ChevronRight, DoorOpen, Hotel, Percent, Sparkles, Tags, Users } from 'lucide-react';
import PageHeader from '../Components/PageHeader';
import AdminLayout from '../Layouts/AdminLayout';
import { useT } from '../lib/i18n';
import { useCan } from '../lib/permissions';
import { useFormat } from '../lib/useFormat';

// Setup steps, each shown only to users who may open it.
const SETUP_ITEMS = [
    { key: 'hotel', href: '/admin/settings/hotel', icon: Hotel, permission: 'hotel_settings.manage' },
    { key: 'users', href: '/admin/users', icon: Users, permission: 'users.manage' },
    { key: 'room_types', href: '/admin/room-types', icon: BedDouble, permission: 'room_types.manage' },
    { key: 'rooms', href: '/admin/rooms', icon: DoorOpen, permission: 'rooms.manage' },
    { key: 'rate_plans', href: '/admin/rate-plans', icon: Tags, permission: 'rate_plans.manage' },
    { key: 'taxes', href: '/admin/taxes', icon: Percent, permission: 'taxes.manage' },
];

export default function Dashboard({ setup }) {
    const t = useT();
    const fmt = useFormat();
    const can = useCan();
    const { auth, hotel } = usePage().props;
    const firstName = (auth?.user?.name ?? '').split(' ')[0];

    const status = {
        hotel: { done: setup.hotel_profile_complete, count: null },
        users: { done: setup.staff_count > 1, count: setup.staff_count },
        room_types: { done: setup.room_type_count > 0, count: setup.room_type_count },
        rooms: { done: setup.room_count > 0, count: setup.room_count },
        rate_plans: { done: setup.rate_plan_count > 0, count: setup.rate_plan_count },
        taxes: { done: setup.tax_count > 0, count: setup.tax_count },
    };
    const items = SETUP_ITEMS.filter((item) => can(item.permission));

    return (
        <>
            <Head title={t('ui.dashboard.title')} />
            <PageHeader
                eyebrow={fmt.stayDate(fmt.today(), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
                title={t('ui.dashboard.welcome', { name: firstName })}
                subtitle={t('ui.dashboard.subtitle', { hotel: hotel?.name ?? '' })}
            />

            <section className="card">
                <header className="card-head">
                    <div className="card-head-l">
                        <h2>{t('ui.dashboard.setup.title')}</h2>
                    </div>
                </header>
                {items.length > 0 ? (
                    <div style={{ padding: 'var(--card-pad)' }}>
                        {items.map((item) => {
                            const { done, count } = status[item.key];

                            return (
                                <Link key={item.key} href={item.href} className="kf-actionrow">
                                    <span className="kf-actionrow-ico">
                                        <item.icon size={16} strokeWidth={1.8} />
                                    </span>
                                    <span className="kf-actionrow-txt">
                                        <b>{t(`ui.dashboard.setup.${item.key}.title`)}</b>
                                        <span>
                                            {count === null
                                                ? t(`ui.dashboard.setup.${item.key}.text`)
                                                : t.choice(`ui.dashboard.setup.${item.key}.text`, count, { count: fmt.number(count) })}
                                        </span>
                                    </span>
                                    <span className={`cell-tag ${done ? 'tag-green' : 'tag-amber'}`}>
                                        {done ? t('ui.dashboard.setup.done') : t('ui.dashboard.setup.todo')}
                                    </span>
                                    <ChevronRight className="kf-actionrow-arr" size={16} />
                                </Link>
                            );
                        })}
                    </div>
                ) : (
                    <div className="empty">
                        <Sparkles size={20} strokeWidth={1.6} />
                        <span>{t('ui.dashboard.coming_soon')}</span>
                    </div>
                )}
            </section>
        </>
    );
}

Dashboard.layout = (page) => <AdminLayout>{page}</AdminLayout>;
