import { Head, router } from '@inertiajs/react';
import { Pencil, Plus, Tags, Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import FilterPopover from '../../Components/FilterPopover';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import { adjustmentLabel } from './Form';

export default function RatePlansIndex({ plans, filters, perPage, roomTypeOptions, currency }) {
    const t = useT();
    const fmt = useFormat();

    const columns = [
        {
            key: 'name',
            label: t('ui.rate_plans.fields.name'),
            sortable: true,
            render: (row) => (
                <div className="id-cell-text">
                    <div className="id-cell-name">
                        {row.name} <span className="cell-tag tag-mute">{row.code}</span>
                    </div>
                    <div className="id-cell-sub">{row.meal_plan_label}</div>
                </div>
            ),
        },
        { key: 'room_type', label: t('ui.rate_plans.fields.room_type'), render: (row) => `${row.room_type.name} (${row.room_type.code})` },
        {
            key: 'price',
            label: t('ui.rate_plans.fields.price'),
            render: (row) =>
                row.parent ? (
                    <span>
                        {t('ui.rate_plans.derived_from', { name: row.parent.name })} {adjustmentLabel(fmt, row.derived_adjust_type, row.derived_adjust_value, currency)}
                    </span>
                ) : (
                    <div className="id-cell-text">
                        <div>{fmt.money(row.base_price, currency)}</div>
                        {row.weekend_price ? <div className="id-cell-sub">{t('ui.rate_plans.weekend_summary', { price: fmt.money(row.weekend_price, currency) })}</div> : null}
                    </div>
                ),
        },
        { key: 'cancellation_policy', label: t('ui.rate_plans.fields.cancellation_policy'), render: (row) => row.cancellation_policy ?? '—' },
        {
            key: 'is_active',
            label: t('ui.rate_plans.fields.status'),
            render: (row) => (
                <div className="chip-list">
                    <StatusBadge value={row.is_active} map="active" />
                    {row.sell_on_channels ? null : <span className="cell-tag tag-mute">{t('ui.rate_plans.direct_only')}</span>}
                </div>
            ),
        },
    ];

    const filterFields = [
        { name: 'room_type_id', label: t('ui.rate_plans.fields.room_type'), placeholder: t('ui.rate_plans.filters.any_type'), options: roomTypeOptions },
        {
            name: 'status',
            label: t('ui.rate_plans.fields.status'),
            placeholder: t('ui.rate_plans.filters.any_status'),
            options: [
                { value: 'active', label: t('enums.active.true') },
                { value: 'inactive', label: t('enums.active.false') },
            ],
        },
    ];

    return (
        <>
            <Head title={t('ui.rate_plans.title')} />
            <PageHeader
                title={t('ui.rate_plans.title')}
                eyebrow={t.choice('ui.rate_plans.count', plans.total, { count: fmt.number(plans.total) })}
                subtitle={t('ui.rate_plans.subtitle')}
                primaryAction={
                    <Button href="/admin/rate-plans/create">
                        <Plus size={15} strokeWidth={1.8} /> {t('ui.rate_plans.new')}
                    </Button>
                }
            />
            <DataTable
                title={t('ui.rate_plans.table_title')}
                columns={columns}
                rows={plans.data}
                paginator={plans}
                baseUrl="/admin/rate-plans"
                query={filters}
                perPage={perPage}
                searchPlaceholder={t('ui.rate_plans.search')}
                recordLabel={t('ui.rate_plans.record_label')}
                emptyMessage={t('ui.rate_plans.empty')}
                emptyIcon={Tags}
                filterControl={<FilterPopover baseUrl="/admin/rate-plans" values={filters} fields={filterFields} />}
                rowActions={(row) => (
                    <RowMenu
                        title={row.name}
                        subtitle={`${row.room_type.name} · ${row.code}`}
                        items={[
                            { key: 'edit', label: t('ui.actions.edit'), icon: Pencil, href: `/admin/rate-plans/${row.id}/edit` },
                            {
                                key: 'delete',
                                label: t('ui.actions.delete'),
                                icon: Trash2,
                                danger: true,
                                confirm: {
                                    title: t('ui.rate_plans.delete.title'),
                                    message: t('ui.rate_plans.delete.message', { name: row.name }),
                                    confirmLabel: t('ui.actions.yes_delete'),
                                },
                                onConfirm: () => router.delete(`/admin/rate-plans/${row.id}`, { preserveScroll: true }),
                            },
                        ]}
                    />
                )}
            />
        </>
    );
}

RatePlansIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
