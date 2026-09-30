import { Head, useForm } from '@inertiajs/react';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import RoomTypeForm from './Form';

export default function RoomTypesCreate({ limits }) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        code: '',
        description: '',
        max_adults: '2',
        max_children: '0',
        max_infants: '0',
        bed_setup: '',
        sort_order: '0',
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/room-types');
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={t('ui.room_types.new')} />
            <PageHeader title={t('ui.room_types.new')} status={t('ui.room_types.create_status')} />
            <RoomTypeForm
                data={data}
                setData={setData}
                errors={errors}
                limits={limits}
                footer={<FormFooter cancelHref="/admin/room-types" processing={processing} submitLabel={t('ui.room_types.save')} />}
            />
        </form>
    );
}

RoomTypesCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
