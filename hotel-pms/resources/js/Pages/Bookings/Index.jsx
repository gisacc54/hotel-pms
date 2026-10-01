import { Head, Link, router } from '@inertiajs/react';
import { CalendarPlus, Plus } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import FilterPopover from '../../Components/FilterPopover';
import PageHeader from '../../Components/PageHeader';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { initials } from '../../lib/format';
import { useT } from '../../lib/i18n';
import { useCan } from '../../lib/permissions';
import { useFormat } from '../../lib/useFormat';
import { buildUrl } from '../../lib/usePopover';

const PERIODS = ['upcoming', 'in_house', 'past', 'all'];

/**
 * Bookings list (FR-4.5), after the template's user tables: find a booking by guest name, phone,
 * email or number; tabs for upcoming, in-house and past stays; filters for status and source.
 */
export default function BookingsIndex({ bookings, filters, perPage, statusOptions, sourceOptions }) {
    const t = useT();
    const fmt = useFormat();
    const can = useCan();

    const columns = [
        {
            key: 'guest',
            label: t('ui.bookings.fields.guest'),
            render: (row) => (
                <Link href={`/admin/bookings/${row.id}`} className="id-cell">
                    <span className="avatar">{initials(row.guest.name)}</span>
                    <span className="id-cell-text">
                        <span className="id-cell-name">{row.guest.name}</span>
                        <span className="id-cell-sub mono">
                            {row.number}
                            {row.ota_reservation_code ? ` · ${row.ota_name ?? ''} ${row.ota_reservation_code}` : ''}
                        </span>
                    </span>
                </Link>
            ),
        },
        {
            key: 'dates',
            label: t('ui.bookings.fields.dates'),
            render: (row) => (
                <div className="id-cell-text">
                    <div>
                        {fmt.stayDate(row.arrival, { day: 'numeric', month: 'short' })} – {fmt.stayDate(row.departure, { day: 'numeric', month: 'short', year: 'numeric' })}
                    </div>
                    <div className="id-cell-sub">{t.choice('ui.bookings.nights', row.nights, { count: fmt.number(row.nights) })}</div>
                </div>
            ),
        },
        {
            key: 'rooms',
            label: t('ui.bookings.fields.rooms'),
            render: (row) => (
                <div className="chip-list">
                    {row.rooms.map((code, index) => (
                        <span key={index} className="cell-tag tag-mute">
                            {code}
                        </span>
                    ))}
                </div>
            ),
        },
        { key: 'source', label: t('ui.bookings.fields.source'), render: (row) => <StatusBadge value={row.source} map="booking_source" /> },
        { key: 'status', label: t('ui.bookings.fields.status'), render: (row) => <StatusBadge value={row.status} map="booking_status" /> },
        { key: 'total_amount', label: t('ui.bookings.fields.total'), align: 'right', mono: true, render: (row) => fmt.money(row.total_amount, row.currency) },
    ];

    const filterFields = [
        { name: 'status', label: t('ui.bookings.fields.status'), options: statusOptions },
        { name: 'source', label: t('ui.bookings.fields.source'), options: sourceOptions },
    ];

    const tabs = (
        <div className="bigtabs" role="tablist" aria-label={t('ui.bookings.periods.label')}>
            {PERIODS.map((period) => (
                <button
                    key={period}
                    type="button"
                    role="tab"
                    aria-selected={filters.period === period}
                    className={`bigtab${filters.period === period ? ' is-active' : ''}`}
                    onClick={() =>
                        router.get(buildUrl('/admin/bookings', { ...filters, period, page: undefined }), {}, { preserveState: true, preserveScroll: true, replace: true })
                    }
                >
                    {t(`ui.bookings.periods.${period}`)}
                </button>
            ))}
        </div>
    );

    return (
        <>
            <Head title={t('ui.bookings.title')} />
            <PageHeader
                title={t('ui.bookings.title')}
                eyebrow={t.choice('ui.bookings.count', bookings.total, { count: fmt.number(bookings.total) })}
                subtitle={t('ui.bookings.subtitle')}
                primaryAction={
                    can('bookings.manage') ? (
                        <Button href="/admin/bookings/create">
                            <Plus size={15} strokeWidth={1.8} /> {t('ui.bookings.new')}
                        </Button>
                    ) : null
                }
            />
            <div style={{ marginBottom: 14 }}>{tabs}</div>
            <DataTable
                title={t(`ui.bookings.periods.${filters.period}`)}
                columns={columns}
                rows={bookings.data}
                paginator={bookings}
                baseUrl="/admin/bookings"
                query={filters}
                perPage={perPage}
                searchPlaceholder={t('ui.bookings.search')}
                recordLabel={t('ui.bookings.record_label')}
                emptyMessage={t('ui.bookings.empty')}
                emptyIcon={CalendarPlus}
                filterControl={<FilterPopover baseUrl="/admin/bookings" values={filters} fields={filterFields} />}
            />
        </>
    );
}

BookingsIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
