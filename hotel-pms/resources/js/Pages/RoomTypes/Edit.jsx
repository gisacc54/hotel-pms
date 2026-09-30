import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import RoomTypeForm from './Form';

export default function RoomTypesEdit({ roomType, limits, deleteBlockedReason }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        name: roomType.name ?? '',
        code: roomType.code ?? '',
        description: roomType.description ?? '',
        max_adults: String(roomType.max_adults ?? ''),
        max_children: String(roomType.max_children ?? ''),
        max_infants: String(roomType.max_infants ?? ''),
        bed_setup: roomType.bed_setup ?? '',
        sort_order: String(roomType.sort_order ?? ''),
        is_active: Boolean(roomType.is_active),
    });

    const submit = (e) => {
        e.preventDefault();
        put(`/admin/room-types/${roomType.id}`);
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={roomType.name} />
            <PageHeader
                title={roomType.name}
                status={t('ui.room_types.edit_status')}
                subtitle={deleteBlockedReason ?? undefined}
                primaryAction={
                    deleteBlockedReason ? null : (
                        <ConfirmDialog
                            title={t('ui.room_types.delete.title')}
                            message={t('ui.room_types.delete.message', { name: roomType.name })}
                            confirmLabel={t('ui.actions.yes_delete')}
                            onConfirm={() => router.delete(`/admin/room-types/${roomType.id}`)}
                            trigger={
                                <Button variant="danger">
                                    <Trash2 size={15} strokeWidth={1.8} /> {t('ui.actions.delete')}
                                </Button>
                            }
                        />
                    )
                }
            />
            <RoomTypeForm
                data={data}
                setData={setData}
                errors={errors}
                limits={limits}
                footer={<FormFooter cancelHref="/admin/room-types" processing={processing} submitLabel={t('ui.actions.save_changes')} />}
            />
        </form>
    );
}

RoomTypesEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
