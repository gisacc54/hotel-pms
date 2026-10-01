import { Head, Link } from '@inertiajs/react';
import { Plus, UserRound } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useCan } from '../../lib/permissions';
import { useFormat } from '../../lib/useFormat';
import { initials } from '../../lib/format';

export default function GuestsIndex({ guests, filters, perPage }) {
    const t = useT();
    const fmt = useFormat();
    const can = useCan();

    const columns = [
        {
            key: 'name',
            label: t('ui.guests.fields.name'),
            render: (row) => (
                <Link href={`/admin/guests/${row.id}`} className="id-cell">
                    <span className="avatar">{initials(row.name)}</span>
                    <span className="id-cell-text">
                        <span className="id-cell-name">{row.name}</span>
                        <span className="id-cell-sub">{[row.email, row.phone].filter(Boolean).join(' · ') || '—'}</span>
                    </span>
                </Link>
            ),
        },
        { key: 'nationality', label: t('ui.guests.fields.nationality'), render: (row) => row.nationality ?? '—' },
        { key: 'stays_count', label: t('ui.guests.fields.stays'), align: 'right', render: (row) => fmt.number(row.stays_count) },
        { key: 'last_stay', label: t('ui.guests.fields.last_stay'), render: (row) => (row.last_stay ? fmt.stayDate(row.last_stay) : '—') },
    ];

    return (
        <>
            <Head title={t('ui.guests.title')} />
            <PageHeader
                title={t('ui.guests.title')}
                eyebrow={t.choice('ui.guests.count', guests.total, { count: fmt.number(guests.total) })}
                subtitle={t('ui.guests.subtitle')}
                primaryAction={
                    can('bookings.manage') ? (
                        <Button href="/admin/guests/create">
                            <Plus size={15} strokeWidth={1.8} /> {t('ui.guests.new')}
                        </Button>
                    ) : null
                }
            />
            <DataTable
                title={t('ui.guests.table_title')}
                columns={columns}
                rows={guests.data}
                paginator={guests}
                baseUrl="/admin/guests"
                query={filters}
                perPage={perPage}
                searchPlaceholder={t('ui.guests.search')}
                recordLabel={t('ui.guests.record_label')}
                emptyMessage={t('ui.guests.empty')}
                emptyIcon={UserRound}
            />
        </>
    );
}

GuestsIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
