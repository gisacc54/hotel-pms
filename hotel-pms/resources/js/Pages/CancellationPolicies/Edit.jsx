import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import CancellationPolicyForm from './Form';

export default function CancellationPoliciesEdit({ policy, feeTypeOptions, currency, deleteBlockedReason }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        name: policy.name ?? '',
        description: policy.description ?? '',
        refundable: policy.free_until_days_before !== null,
        free_until_days_before: policy.free_until_days_before !== null ? String(policy.free_until_days_before) : '2',
        fee_type: policy.fee_type,
        fee_percent: policy.fee_percent ? String(Number.parseFloat(policy.fee_percent)) : '',
        fee_amount: policy.fee_amount ?? '',
        sort_order: String(policy.sort_order ?? '0'),
        is_active: Boolean(policy.is_active),
    });

    const submit = (e) => {
        e.preventDefault();
        put(`/admin/cancellation-policies/${policy.id}`);
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={policy.name} />
            <PageHeader
                title={policy.name}
                status={t('ui.cancellation_policies.edit_status')}
                subtitle={deleteBlockedReason ?? undefined}
                primaryAction={
                    deleteBlockedReason ? null : (
                        <ConfirmDialog
                            title={t('ui.cancellation_policies.delete.title')}
                            message={t('ui.cancellation_policies.delete.message', { name: policy.name })}
                            confirmLabel={t('ui.actions.yes_delete')}
                            onConfirm={() => router.delete(`/admin/cancellation-policies/${policy.id}`)}
                            trigger={
                                <Button variant="danger">
                                    <Trash2 size={15} strokeWidth={1.8} /> {t('ui.actions.delete')}
                                </Button>
                            }
                        />
                    )
                }
            />
            <CancellationPolicyForm
                data={data}
                setData={setData}
                errors={errors}
                feeTypeOptions={feeTypeOptions}
                currency={currency}
                footer={<FormFooter cancelHref="/admin/cancellation-policies" processing={processing} submitLabel={t('ui.actions.save_changes')} />}
            />
        </form>
    );
}

CancellationPoliciesEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
