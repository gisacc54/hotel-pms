import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import PaymentMethodForm from './Form';

export default function PaymentMethodsEdit({ method, typeOptions }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        name: method.name ?? '',
        type: method.type,
        sort_order: String(method.sort_order ?? '0'),
        is_active: Boolean(method.is_active),
    });

    const submit = (e) => {
        e.preventDefault();
        put(`/admin/payment-methods/${method.id}`);
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={method.name} />
            <PageHeader
                title={method.name}
                status={t('ui.payment_methods.edit_status')}
                primaryAction={
                    <ConfirmDialog
                        title={t('ui.payment_methods.delete.title')}
                        message={t('ui.payment_methods.delete.message', { name: method.name })}
                        confirmLabel={t('ui.actions.yes_delete')}
                        onConfirm={() => router.delete(`/admin/payment-methods/${method.id}`)}
                        trigger={
                            <Button variant="danger">
                                <Trash2 size={15} strokeWidth={1.8} /> {t('ui.actions.delete')}
                            </Button>
                        }
                    />
                }
            />
            <PaymentMethodForm
                data={data}
                setData={setData}
                errors={errors}
                typeOptions={typeOptions}
                footer={<FormFooter cancelHref="/admin/payment-methods" processing={processing} submitLabel={t('ui.actions.save_changes')} />}
            />
        </form>
    );
}

PaymentMethodsEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
