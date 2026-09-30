import { Head, router } from '@inertiajs/react';
import { Plus, Undo2, Wrench } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import FilterPopover from '../../Components/FilterPopover';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

export default function RoomBlocksIndex({ blocks, filters, perPage }) {
    const t = useT();
    const fmt = useFormat();

    const columns = [
        {
            key: 'nights',
            label: t('ui.room_blocks.fields.nights'),
            render: (row) => (
                <div className="id-cell-text">
                    <div className="id-cell-name">
                        {fmt.stayDate(row.first_night)} – {fmt.stayDate(row.last_night)}
                    </div>
                    <div className="id-cell-sub">{t('ui.room_blocks.created_by', { name: row.created_by ?? t('ui.room_blocks.system') })}</div>
                </div>
            ),
        },
        {
            key: 'rooms',
            label: t('ui.room_blocks.fields.rooms'),
            render: (row) => (
                <div className="chip-list">
                    {row.rooms.map((number) => (
                        <span key={number} className="cell-tag tag-mute">
                            {number}
                        </span>
                    ))}
                </div>
            ),
        },
        {
            key: 'reason',
            label: t('ui.room_blocks.fields.reason'),
            render: (row) => (
                <div className="id-cell-text">
                    <div>{row.reason}</div>
                    {row.notes ? <div className="id-cell-sub">{row.notes}</div> : null}
                </div>
            ),
        },
        {
            key: 'status',
            label: t('ui.room_blocks.fields.status'),
            render: (row) => (
                <div className="id-cell-text">
                    <StatusBadge value={row.released_at ? 'released' : 'active'} map="block_status" />
                    {row.released_at ? <div className="id-cell-sub">{fmt.dateTime(row.released_at)}</div> : null}
                </div>
            ),
        },
    ];

    const statusField = {
        name: 'status',
        label: t('ui.room_blocks.fields.status'),
        placeholder: t('ui.room_blocks.filters.active'),
        options: [
            { value: 'released', label: t('enums.block_status.released') },
            { value: 'all', label: t('ui.room_blocks.filters.all') },
        ],
    };

    return (
        <>
            <Head title={t('ui.room_blocks.title')} />
            <PageHeader
                title={t('ui.room_blocks.title')}
                eyebrow={t.choice('ui.room_blocks.count', blocks.total, { count: fmt.number(blocks.total) })}
                subtitle={t('ui.room_blocks.subtitle')}
                primaryAction={
                    <Button href="/admin/room-blocks/create">
                        <Plus size={15} strokeWidth={1.8} /> {t('ui.room_blocks.new')}
                    </Button>
                }
            />
            <DataTable
                title={t('ui.room_blocks.table_title')}
                columns={columns}
                rows={blocks.data}
                paginator={blocks}
                baseUrl="/admin/room-blocks"
                query={filters}
                perPage={perPage}
                searchPlaceholder={t('ui.room_blocks.search')}
                recordLabel={t('ui.room_blocks.record_label')}
                emptyMessage={t('ui.room_blocks.empty')}
                emptyIcon={Wrench}
                filterControl={<FilterPopover baseUrl="/admin/room-blocks" values={filters.status === 'active' ? { ...filters, status: undefined } : filters} fields={[statusField]} />}
                rowActions={(row) =>
                    row.released_at ? null : (
                        <RowMenu
                            title={row.reason}
                            subtitle={`${fmt.stayDate(row.first_night)} – ${fmt.stayDate(row.last_night)}`}
                            items={[
                                {
                                    key: 'release',
                                    label: t('ui.room_blocks.release.action'),
                                    icon: Undo2,
                                    confirm: {
                                        title: t('ui.room_blocks.release.title'),
                                        message: t('ui.room_blocks.release.message', { rooms: row.rooms.join(', ') }),
                                        confirmLabel: t('ui.room_blocks.release.confirm'),
                                        confirmVariant: 'primary',
                                    },
                                    onConfirm: () => router.patch(`/admin/room-blocks/${row.id}/release`, {}, { preserveScroll: true }),
                                },
                            ]}
                        />
                    )
                }
            />
        </>
    );
}

RoomBlocksIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
