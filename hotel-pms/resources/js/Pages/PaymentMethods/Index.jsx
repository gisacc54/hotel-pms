import { Head, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2, Wallet } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';

export default function PaymentMethodsIndex({ methods }) {
    const t = useT();

    const columns = [
        { key: 'name', label: t('ui.payment_methods.fields.name'), render: (row) => <span className="id-cell-name">{row.name}</span> },
        { key: 'type', label: t('ui.payment_methods.fields.type'), render: (row) => row.type_label },
        { key: 'is_active', label: t('ui.payment_methods.fields.status'), render: (row) => <StatusBadge value={row.is_active} map="active" /> },
    ];

    return (
        <>
            <Head title={t('ui.payment_methods.title')} />
            <PageHeader
                title={t('ui.payment_methods.title')}
                subtitle={t('ui.payment_methods.subtitle')}
                primaryAction={
                    <Button href="/admin/payment-methods/create">
                        <Plus size={15} strokeWidth={1.8} /> {t('ui.payment_methods.new')}
                    </Button>
                }
            />
            <DataTable
                title={t('ui.payment_methods.table_title')}
                columns={columns}
                rows={methods}
                baseUrl="/admin/payment-methods"
                searchable={false}
                recordLabel={t('ui.payment_methods.record_label')}
                emptyMessage={t('ui.payment_methods.empty')}
                emptyIcon={Wallet}
                rowActions={(row) => (
                    <RowMenu
                        title={row.name}
                        items={[
                            { key: 'edit', label: t('ui.actions.edit'), icon: Pencil, href: `/admin/payment-methods/${row.id}/edit` },
                            {
                                key: 'delete',
                                label: t('ui.actions.delete'),
                                icon: Trash2,
                                danger: true,
                                confirm: {
                                    title: t('ui.payment_methods.delete.title'),
                                    message: t('ui.payment_methods.delete.message', { name: row.name }),
                                    confirmLabel: t('ui.actions.yes_delete'),
                                },
                                onConfirm: () => router.delete(`/admin/payment-methods/${row.id}`, { preserveScroll: true }),
                            },
                        ]}
                    />
                )}
            />
        </>
    );
}

PaymentMethodsIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
