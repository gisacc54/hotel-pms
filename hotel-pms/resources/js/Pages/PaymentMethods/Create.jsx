import { Head, useForm } from '@inertiajs/react';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import PaymentMethodForm from './Form';

export default function PaymentMethodsCreate({ typeOptions }) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({ name: '', type: 'mobile_money', sort_order: '0', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/payment-methods');
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={t('ui.payment_methods.new')} />
            <PageHeader title={t('ui.payment_methods.new')} status={t('ui.payment_methods.create_status')} />
            <PaymentMethodForm
                data={data}
                setData={setData}
                errors={errors}
                typeOptions={typeOptions}
                footer={<FormFooter cancelHref="/admin/payment-methods" processing={processing} submitLabel={t('ui.payment_methods.save')} />}
            />
        </form>
    );
}

PaymentMethodsCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
