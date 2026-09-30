import { Head, useForm } from '@inertiajs/react';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import CancellationPolicyForm from './Form';

export default function CancellationPoliciesCreate({ feeTypeOptions, currency }) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        description: '',
        refundable: true,
        free_until_days_before: '2',
        fee_type: 'first_night',
        fee_percent: '',
        fee_amount: '',
        sort_order: '0',
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/cancellation-policies');
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={t('ui.cancellation_policies.new')} />
            <PageHeader title={t('ui.cancellation_policies.new')} status={t('ui.cancellation_policies.create_status')} />
            <CancellationPolicyForm
                data={data}
                setData={setData}
                errors={errors}
                feeTypeOptions={feeTypeOptions}
                currency={currency}
                footer={<FormFooter cancelHref="/admin/cancellation-policies" processing={processing} submitLabel={t('ui.cancellation_policies.save')} />}
            />
        </form>
    );
}

CancellationPoliciesCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
