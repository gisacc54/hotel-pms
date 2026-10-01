import { Head, useForm } from '@inertiajs/react';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import GuestForm from './Form';

export default function GuestsEdit({ guest, countries, documentTypes }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        first_name: guest.first_name ?? '',
        last_name: guest.last_name ?? '',
        email: guest.email ?? '',
        phone: guest.phone ?? '',
        nationality: guest.nationality ?? '',
        country_code: guest.country_code ?? '',
        city: guest.city ?? '',
        address: guest.address ?? '',
        date_of_birth: guest.date_of_birth ?? '',
    });
    const name = `${guest.first_name} ${guest.last_name}`;

    const submit = (e) => {
        e.preventDefault();
        put(`/admin/guests/${guest.id}`);
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={name} />
            <PageHeader title={name} status={t('ui.guests.edit_status')} />
            <GuestForm
                data={data}
                setData={setData}
                errors={errors}
                countries={countries}
                documentTypes={documentTypes}
                footer={<FormFooter cancelHref={`/admin/guests/${guest.id}`} processing={processing} submitLabel={t('ui.actions.save_changes')} />}
            />
        </form>
    );
}

GuestsEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
