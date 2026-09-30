import { Head, useForm } from '@inertiajs/react';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import TaxForm from './Form';

export default function TaxesCreate(options) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        calculation: 'percent',
        rate: '',
        amount: '',
        basis: 'per_person_night',
        is_inclusive: true,
        applies_to_rooms: true,
        applies_to_extras: false,
        sort_order: '0',
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/taxes');
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={t('ui.taxes.new')} />
            <PageHeader title={t('ui.taxes.new')} status={t('ui.taxes.create_status')} />
            <TaxForm data={data} setData={setData} errors={errors} {...options} footer={<FormFooter cancelHref="/admin/taxes" processing={processing} submitLabel={t('ui.taxes.save')} />} />
        </form>
    );
}

TaxesCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
