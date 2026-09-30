import { Head, router } from '@inertiajs/react';
import { DoorOpen, Pencil, Plus, Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import FilterPopover from '../../Components/FilterPopover';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

export default function RoomsIndex({ rooms, filters, perPage, roomTypeOptions }) {
    const t = useT();
    const fmt = useFormat();

    const columns = [
        {
            key: 'number',
            label: t('ui.rooms.fields.number'),
            sortable: true,
            render: (row) => (
                <div className="id-cell-text">
                    <div className="id-cell-name">{row.number}</div>
                    {row.floor ? <div className="id-cell-sub">{t('ui.rooms.floor_label', { floor: row.floor })}</div> : null}
                </div>
            ),
        },
        {
            key: 'room_type',
            label: t('ui.rooms.fields.room_type'),
            render: (row) => (
                <span>
                    {row.room_type.name} <span className="cell-tag tag-mute">{row.room_type.code}</span>
                </span>
            ),
        },
        { key: 'floor', label: t('ui.rooms.fields.floor'), sortable: true },
        { key: 'is_active', label: t('ui.rooms.fields.status'), render: (row) => <StatusBadge value={row.is_active} map="active" /> },
        { key: 'updated_at', label: t('ui.rooms.fields.updated_at'), sortable: true, render: (row) => fmt.dateTime(row.updated_at) },
    ];

    const filterFields = [
        { name: 'room_type_id', label: t('ui.rooms.fields.room_type'), placeholder: t('ui.rooms.filters.any_type'), options: roomTypeOptions },
        {
            name: 'status',
            label: t('ui.rooms.fields.status'),
            placeholder: t('ui.rooms.filters.any_status'),
            options: [
                { value: 'active', label: t('enums.active.true') },
                { value: 'inactive', label: t('enums.active.false') },
            ],
        },
    ];

    return (
        <>
            <Head title={t('ui.rooms.title')} />
            <PageHeader
                title={t('ui.rooms.title')}
                eyebrow={t.choice('ui.rooms.count', rooms.total, { count: fmt.number(rooms.total) })}
                subtitle={t('ui.rooms.subtitle')}
                primaryAction={
                    <Button href="/admin/rooms/create">
                        <Plus size={15} strokeWidth={1.8} /> {t('ui.rooms.new')}
                    </Button>
                }
            />
            <DataTable
                title={t('ui.rooms.table_title')}
                columns={columns}
                rows={rooms.data}
                paginator={rooms}
                baseUrl="/admin/rooms"
                query={filters}
                perPage={perPage}
                searchPlaceholder={t('ui.rooms.search')}
                recordLabel={t('ui.rooms.record_label')}
                emptyMessage={t('ui.rooms.empty')}
                emptyIcon={DoorOpen}
                filterControl={<FilterPopover baseUrl="/admin/rooms" values={filters} fields={filterFields} />}
                rowActions={(row) => (
                    <RowMenu
                        title={t('ui.rooms.room_label', { number: row.number })}
                        subtitle={row.room_type.name}
                        items={[
                            { key: 'edit', label: t('ui.actions.edit'), icon: Pencil, href: `/admin/rooms/${row.id}/edit` },
                            {
                                key: 'delete',
                                label: t('ui.actions.delete'),
                                icon: Trash2,
                                danger: true,
                                confirm: {
                                    title: t('ui.rooms.delete.title'),
                                    message: t('ui.rooms.delete.message', { number: row.number }),
                                    confirmLabel: t('ui.actions.yes_delete'),
                                },
                                onConfirm: () => router.delete(`/admin/rooms/${row.id}`, { preserveScroll: true }),
                            },
                        ]}
                    />
                )}
            />
        </>
    );
}

RoomsIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
