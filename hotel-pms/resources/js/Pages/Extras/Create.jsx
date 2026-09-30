import { Head, useForm } from '@inertiajs/react';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import ExtraForm from './Form';

export default function ExtrasCreate(options) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({ name: '', description: '', price: '', pricing_mode: 'per_person_night', sort_order: '0', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/extras');
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={t('ui.extras.new')} />
            <PageHeader title={t('ui.extras.new')} status={t('ui.extras.create_status')} />
            <ExtraForm data={data} setData={setData} errors={errors} {...options} footer={<FormFooter cancelHref="/admin/extras" processing={processing} submitLabel={t('ui.extras.save')} />} />
        </form>
    );
}

ExtrasCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
