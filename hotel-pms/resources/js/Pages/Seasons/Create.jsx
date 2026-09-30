import { Head, useForm } from '@inertiajs/react';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import SeasonForm, { initialPrices } from './Form';

export default function SeasonsCreate({ plans, currency }) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        first_night: '',
        last_night: '',
        is_active: true,
        prices: initialPrices(plans),
    });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/seasons');
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={t('ui.seasons.new')} />
            <PageHeader title={t('ui.seasons.new')} status={t('ui.seasons.create_status')} />
            <SeasonForm
                data={data}
                setData={setData}
                errors={errors}
                plans={plans}
                currency={currency}
                footer={<FormFooter cancelHref="/admin/seasons" processing={processing} submitLabel={t('ui.seasons.save')} />}
            />
        </form>
    );
}

SeasonsCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
