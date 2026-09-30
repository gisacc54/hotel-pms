import { Head, router } from '@inertiajs/react';
import { BedDouble, Pencil, Plus, Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import FilterPopover from '../../Components/FilterPopover';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

export default function RoomTypesIndex({ roomTypes, filters, perPage }) {
    const t = useT();
    const fmt = useFormat();

    const columns = [
        {
            key: 'name',
            label: t('ui.room_types.fields.name'),
            sortable: true,
            render: (row) => (
                <div className="id-cell-text">
                    <div className="id-cell-name">{row.name}</div>
                    {row.bed_setup ? <div className="id-cell-sub">{row.bed_setup}</div> : null}
                </div>
            ),
        },
        { key: 'code', label: t('ui.room_types.fields.code'), sortable: true, mono: true },
        {
            key: 'max_adults',
            label: t('ui.room_types.fields.occupancy'),
            sortable: true,
            render: (row) =>
                t('ui.room_types.occupancy_summary', {
                    adults: fmt.number(row.max_adults),
                    children: fmt.number(row.max_children),
                    infants: fmt.number(row.max_infants),
                }),
        },
        { key: 'sort_order', label: t('ui.room_types.fields.sort_order'), sortable: true, align: 'right' },
        {
            key: 'is_active',
            label: t('ui.room_types.fields.status'),
            render: (row) => <StatusBadge value={row.is_active} map="active" />,
        },
        {
            key: 'updated_at',
            label: t('ui.room_types.fields.updated_at'),
            sortable: true,
            render: (row) => fmt.dateTime(row.updated_at),
        },
    ];

    const statusField = {
        name: 'status',
        label: t('ui.room_types.fields.status'),
        placeholder: t('ui.room_types.filters.any_status'),
        options: [
            { value: 'active', label: t('enums.active.true') },
            { value: 'inactive', label: t('enums.active.false') },
        ],
    };

    return (
        <>
            <Head title={t('ui.room_types.title')} />
            <PageHeader
                title={t('ui.room_types.title')}
                eyebrow={t.choice('ui.room_types.count', roomTypes.total, { count: fmt.number(roomTypes.total) })}
                subtitle={t('ui.room_types.subtitle')}
                primaryAction={
                    <Button href="/admin/room-types/create">
                        <Plus size={15} strokeWidth={1.8} /> {t('ui.room_types.new')}
                    </Button>
                }
            />
            <DataTable
                title={t('ui.room_types.table_title')}
                columns={columns}
                rows={roomTypes.data}
                paginator={roomTypes}
                baseUrl="/admin/room-types"
                query={filters}
                perPage={perPage}
                searchPlaceholder={t('ui.room_types.search')}
                recordLabel={t('ui.room_types.record_label')}
                emptyMessage={t('ui.room_types.empty')}
                emptyIcon={BedDouble}
                filterControl={<FilterPopover baseUrl="/admin/room-types" values={filters} fields={[statusField]} />}
                rowActions={(row) => (
                    <RowMenu
                        title={row.name}
                        subtitle={row.code}
                        items={[
                            { key: 'edit', label: t('ui.actions.edit'), icon: Pencil, href: `/admin/room-types/${row.id}/edit` },
                            {
                                key: 'delete',
                                label: t('ui.actions.delete'),
                                icon: Trash2,
                                danger: true,
                                confirm: {
                                    title: t('ui.room_types.delete.title'),
                                    message: t('ui.room_types.delete.message', { name: row.name }),
                                    confirmLabel: t('ui.actions.yes_delete'),
                                },
                                onConfirm: () => router.delete(`/admin/room-types/${row.id}`, { preserveScroll: true }),
                            },
                        ]}
                    />
                )}
            />
        </>
    );
}

RoomTypesIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
