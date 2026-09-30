import { Head, router } from '@inertiajs/react';
import { Pencil, Percent, Plus, Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import { taxSummary } from './Form';

export default function TaxesIndex({ taxes, currency }) {
    const t = useT();
    const fmt = useFormat();

    const columns = [
        { key: 'name', label: t('ui.taxes.fields.name'), render: (row) => <span className="id-cell-name">{row.name}</span> },
        { key: 'summary', label: t('ui.taxes.fields.amount'), render: (row) => taxSummary(t, fmt, row, currency, row.basis_label?.toLowerCase()) },
        {
            key: 'applies',
            label: t('ui.taxes.fields.applies'),
            render: (row) => [row.applies_to_rooms ? t('ui.taxes.rooms') : null, row.applies_to_extras ? t('ui.taxes.extras') : null].filter(Boolean).join(', '),
        },
        { key: 'is_active', label: t('ui.taxes.fields.status'), render: (row) => <StatusBadge value={row.is_active} map="active" /> },
    ];

    return (
        <>
            <Head title={t('ui.taxes.title')} />
            <PageHeader
                title={t('ui.taxes.title')}
                subtitle={t('ui.taxes.subtitle')}
                primaryAction={
                    <Button href="/admin/taxes/create">
                        <Plus size={15} strokeWidth={1.8} /> {t('ui.taxes.new')}
                    </Button>
                }
            />
            <DataTable
                title={t('ui.taxes.table_title')}
                columns={columns}
                rows={taxes}
                baseUrl="/admin/taxes"
                searchable={false}
                recordLabel={t('ui.taxes.record_label')}
                emptyMessage={t('ui.taxes.empty')}
                emptyIcon={Percent}
                rowActions={(row) => (
                    <RowMenu
                        title={row.name}
                        items={[
                            { key: 'edit', label: t('ui.actions.edit'), icon: Pencil, href: `/admin/taxes/${row.id}/edit` },
                            {
                                key: 'delete',
                                label: t('ui.actions.delete'),
                                icon: Trash2,
                                danger: true,
                                confirm: { title: t('ui.taxes.delete.title'), message: t('ui.taxes.delete.message', { name: row.name }), confirmLabel: t('ui.actions.yes_delete') },
                                onConfirm: () => router.delete(`/admin/taxes/${row.id}`, { preserveScroll: true }),
                            },
                        ]}
                    />
                )}
            />
        </>
    );
}

TaxesIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
