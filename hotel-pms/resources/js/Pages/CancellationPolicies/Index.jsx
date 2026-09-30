import { Head, router } from '@inertiajs/react';
import { CalendarX, Pencil, Plus, Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import FilterPopover from '../../Components/FilterPopover';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import { policySummary } from './Form';

export default function CancellationPoliciesIndex({ policies, filters, perPage }) {
    const t = useT();
    const fmt = useFormat();
    const { currency } = fmt;

    const columns = [
        {
            key: 'name',
            label: t('ui.cancellation_policies.fields.name'),
            render: (row) => (
                <div className="id-cell-text">
                    <div className="id-cell-name">{row.name}</div>
                    <div className="id-cell-sub">{policySummary(t, fmt, row, currency)}</div>
                </div>
            ),
        },
        { key: 'rate_plans_count', label: t('ui.cancellation_policies.fields.rate_plans'), align: 'right', render: (row) => fmt.number(row.rate_plans_count) },
        { key: 'is_active', label: t('ui.cancellation_policies.fields.status'), render: (row) => <StatusBadge value={row.is_active} map="active" /> },
    ];

    const statusField = {
        name: 'status',
        label: t('ui.cancellation_policies.fields.status'),
        placeholder: t('ui.cancellation_policies.filters.any_status'),
        options: [
            { value: 'active', label: t('enums.active.true') },
            { value: 'inactive', label: t('enums.active.false') },
        ],
    };

    return (
        <>
            <Head title={t('ui.cancellation_policies.title')} />
            <PageHeader
                title={t('ui.cancellation_policies.title')}
                eyebrow={t.choice('ui.cancellation_policies.count', policies.total, { count: fmt.number(policies.total) })}
                subtitle={t('ui.cancellation_policies.subtitle')}
                primaryAction={
                    <Button href="/admin/cancellation-policies/create">
                        <Plus size={15} strokeWidth={1.8} /> {t('ui.cancellation_policies.new')}
                    </Button>
                }
            />
            <DataTable
                title={t('ui.cancellation_policies.table_title')}
                columns={columns}
                rows={policies.data}
                paginator={policies}
                baseUrl="/admin/cancellation-policies"
                query={filters}
                perPage={perPage}
                searchPlaceholder={t('ui.cancellation_policies.search')}
                recordLabel={t('ui.cancellation_policies.record_label')}
                emptyMessage={t('ui.cancellation_policies.empty')}
                emptyIcon={CalendarX}
                filterControl={<FilterPopover baseUrl="/admin/cancellation-policies" values={filters} fields={[statusField]} />}
                rowActions={(row) => (
                    <RowMenu
                        title={row.name}
                        items={[
                            { key: 'edit', label: t('ui.actions.edit'), icon: Pencil, href: `/admin/cancellation-policies/${row.id}/edit` },
                            {
                                key: 'delete',
                                label: t('ui.actions.delete'),
                                icon: Trash2,
                                danger: true,
                                confirm: {
                                    title: t('ui.cancellation_policies.delete.title'),
                                    message: t('ui.cancellation_policies.delete.message', { name: row.name }),
                                    confirmLabel: t('ui.actions.yes_delete'),
                                },
                                onConfirm: () => router.delete(`/admin/cancellation-policies/${row.id}`, { preserveScroll: true }),
                            },
                        ]}
                    />
                )}
            />
        </>
    );
}

CancellationPoliciesIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
