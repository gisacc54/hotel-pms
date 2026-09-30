import { Head, router } from '@inertiajs/react';
import { Pencil, Plus, SunSnow, Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import FilterPopover from '../../Components/FilterPopover';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

export default function SeasonsIndex({ seasons, filters, perPage }) {
    const t = useT();
    const fmt = useFormat();

    const columns = [
        { key: 'name', label: t('ui.seasons.fields.name'), render: (row) => <span className="id-cell-name">{row.name}</span> },
        {
            key: 'nights',
            label: t('ui.seasons.fields.nights'),
            render: (row) => `${fmt.stayDate(row.first_night)} – ${fmt.stayDate(row.last_night)}`,
        },
        { key: 'prices_count', label: t('ui.seasons.fields.prices_count'), align: 'right', render: (row) => fmt.number(row.prices_count) },
        { key: 'is_active', label: t('ui.seasons.fields.status'), render: (row) => <StatusBadge value={row.is_active} map="active" /> },
    ];

    const statusField = {
        name: 'status',
        label: t('ui.seasons.fields.status'),
        placeholder: t('ui.seasons.filters.any_status'),
        options: [
            { value: 'active', label: t('enums.active.true') },
            { value: 'inactive', label: t('enums.active.false') },
        ],
    };

    return (
        <>
            <Head title={t('ui.seasons.title')} />
            <PageHeader
                title={t('ui.seasons.title')}
                eyebrow={t.choice('ui.seasons.count', seasons.total, { count: fmt.number(seasons.total) })}
                subtitle={t('ui.seasons.subtitle')}
                primaryAction={
                    <Button href="/admin/seasons/create">
                        <Plus size={15} strokeWidth={1.8} /> {t('ui.seasons.new')}
                    </Button>
                }
            />
            <DataTable
                title={t('ui.seasons.table_title')}
                columns={columns}
                rows={seasons.data}
                paginator={seasons}
                baseUrl="/admin/seasons"
                query={filters}
                perPage={perPage}
                searchPlaceholder={t('ui.seasons.search')}
                recordLabel={t('ui.seasons.record_label')}
                emptyMessage={t('ui.seasons.empty')}
                emptyIcon={SunSnow}
                filterControl={<FilterPopover baseUrl="/admin/seasons" values={filters} fields={[statusField]} />}
                rowActions={(row) => (
                    <RowMenu
                        title={row.name}
                        items={[
                            { key: 'edit', label: t('ui.actions.edit'), icon: Pencil, href: `/admin/seasons/${row.id}/edit` },
                            {
                                key: 'delete',
                                label: t('ui.actions.delete'),
                                icon: Trash2,
                                danger: true,
                                confirm: {
                                    title: t('ui.seasons.delete.title'),
                                    message: t('ui.seasons.delete.message', { name: row.name }),
                                    confirmLabel: t('ui.actions.yes_delete'),
                                },
                                onConfirm: () => router.delete(`/admin/seasons/${row.id}`, { preserveScroll: true }),
                            },
                        ]}
                    />
                )}
            />
        </>
    );
}

SeasonsIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
