import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import TaxForm from './Form';

export default function TaxesEdit({ tax, ...options }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        name: tax.name ?? '',
        calculation: tax.calculation,
        rate: tax.rate ? String(Number.parseFloat(tax.rate)) : '',
        amount: tax.amount ?? '',
        basis: tax.basis ?? 'per_person_night',
        is_inclusive: Boolean(tax.is_inclusive),
        applies_to_rooms: Boolean(tax.applies_to_rooms),
        applies_to_extras: Boolean(tax.applies_to_extras),
        sort_order: String(tax.sort_order ?? '0'),
        is_active: Boolean(tax.is_active),
    });

    const submit = (e) => {
        e.preventDefault();
        put(`/admin/taxes/${tax.id}`);
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={tax.name} />
            <PageHeader
                title={tax.name}
                status={t('ui.taxes.edit_status')}
                primaryAction={
                    <ConfirmDialog
                        title={t('ui.taxes.delete.title')}
                        message={t('ui.taxes.delete.message', { name: tax.name })}
                        confirmLabel={t('ui.actions.yes_delete')}
                        onConfirm={() => router.delete(`/admin/taxes/${tax.id}`)}
                        trigger={
                            <Button variant="danger">
                                <Trash2 size={15} strokeWidth={1.8} /> {t('ui.actions.delete')}
                            </Button>
                        }
                    />
                }
            />
            <TaxForm data={data} setData={setData} errors={errors} {...options} footer={<FormFooter cancelHref="/admin/taxes" processing={processing} submitLabel={t('ui.actions.save_changes')} />} />
        </form>
    );
}

TaxesEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
