import { Head, useForm } from '@inertiajs/react';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import GuestForm from './Form';

export default function GuestsCreate({ countries, documentTypes }) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        nationality: '',
        country_code: '',
        city: '',
        address: '',
        date_of_birth: '',
        document: { type: 'passport', number: '', issuing_country: '', expiry_date: '', verified: false },
    });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/guests');
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={t('ui.guests.new')} />
            <PageHeader title={t('ui.guests.new')} status={t('ui.guests.create_status')} />
            <GuestForm
                data={data}
                setData={setData}
                errors={errors}
                countries={countries}
                documentTypes={documentTypes}
                withDocument
                footer={<FormFooter cancelHref="/admin/guests" processing={processing} submitLabel={t('ui.guests.save')} />}
            />
        </form>
    );
}

GuestsCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
