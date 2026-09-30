import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import RoomForm from './Form';

export default function RoomsEdit({ room, roomTypeOptions, deleteBlockedReason }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        number: room.number ?? '',
        room_type_id: String(room.room_type_id ?? ''),
        floor: room.floor ?? '',
        notes: room.notes ?? '',
        sort_order: String(room.sort_order ?? '0'),
        is_active: Boolean(room.is_active),
    });
    const title = t('ui.rooms.room_label', { number: room.number });

    const submit = (e) => {
        e.preventDefault();
        put(`/admin/rooms/${room.id}`);
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={title} />
            <PageHeader
                title={title}
                status={t('ui.rooms.edit_status')}
                subtitle={deleteBlockedReason ?? undefined}
                primaryAction={
                    deleteBlockedReason ? null : (
                        <ConfirmDialog
                            title={t('ui.rooms.delete.title')}
                            message={t('ui.rooms.delete.message', { number: room.number })}
                            confirmLabel={t('ui.actions.yes_delete')}
                            onConfirm={() => router.delete(`/admin/rooms/${room.id}`)}
                            trigger={
                                <Button variant="danger">
                                    <Trash2 size={15} strokeWidth={1.8} /> {t('ui.actions.delete')}
                                </Button>
                            }
                        />
                    )
                }
            />
            <RoomForm
                data={data}
                setData={setData}
                errors={errors}
                roomTypeOptions={roomTypeOptions}
                footer={<FormFooter cancelHref="/admin/rooms" processing={processing} submitLabel={t('ui.actions.save_changes')} />}
            />
        </form>
    );
}

RoomsEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
