import { Head, router } from '@inertiajs/react';
import { Coffee, Pencil, Plus, Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

export default function ExtrasIndex({ extras, currency }) {
    const t = useT();
    const fmt = useFormat();

    const columns = [
        {
            key: 'name',
            label: t('ui.extras.fields.name'),
            render: (row) => (
                <div className="id-cell-text">
                    <div className="id-cell-name">{row.name}</div>
                    {row.description ? <div className="id-cell-sub">{row.description}</div> : null}
                </div>
            ),
        },
        { key: 'price', label: t('ui.extras.fields.price'), align: 'right', render: (row) => fmt.money(row.price, currency) },
        { key: 'pricing_mode', label: t('ui.extras.fields.pricing_mode'), render: (row) => row.pricing_mode_label },
        { key: 'is_active', label: t('ui.extras.fields.status'), render: (row) => <StatusBadge value={row.is_active} map="active" /> },
    ];

    return (
        <>
            <Head title={t('ui.extras.title')} />
            <PageHeader
                title={t('ui.extras.title')}
                subtitle={t('ui.extras.subtitle')}
                primaryAction={
                    <Button href="/admin/extras/create">
                        <Plus size={15} strokeWidth={1.8} /> {t('ui.extras.new')}
                    </Button>
                }
            />
            <DataTable
                title={t('ui.extras.table_title')}
                columns={columns}
                rows={extras}
                baseUrl="/admin/extras"
                searchable={false}
                recordLabel={t('ui.extras.record_label')}
                emptyMessage={t('ui.extras.empty')}
                emptyIcon={Coffee}
                rowActions={(row) => (
                    <RowMenu
                        title={row.name}
                        items={[
                            { key: 'edit', label: t('ui.actions.edit'), icon: Pencil, href: `/admin/extras/${row.id}/edit` },
                            {
                                key: 'delete',
                                label: t('ui.actions.delete'),
                                icon: Trash2,
                                danger: true,
                                confirm: { title: t('ui.extras.delete.title'), message: t('ui.extras.delete.message', { name: row.name }), confirmLabel: t('ui.actions.yes_delete') },
                                onConfirm: () => router.delete(`/admin/extras/${row.id}`, { preserveScroll: true }),
                            },
                        ]}
                    />
                )}
            />
        </>
    );
}

ExtrasIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
