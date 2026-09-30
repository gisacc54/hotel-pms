import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import ExtraForm from './Form';

export default function ExtrasEdit({ extra, ...options }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        name: extra.name ?? '',
        description: extra.description ?? '',
        price: extra.price ?? '',
        pricing_mode: extra.pricing_mode,
        sort_order: String(extra.sort_order ?? '0'),
        is_active: Boolean(extra.is_active),
    });

    const submit = (e) => {
        e.preventDefault();
        put(`/admin/extras/${extra.id}`);
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={extra.name} />
            <PageHeader
                title={extra.name}
                status={t('ui.extras.edit_status')}
                primaryAction={
                    <ConfirmDialog
                        title={t('ui.extras.delete.title')}
                        message={t('ui.extras.delete.message', { name: extra.name })}
                        confirmLabel={t('ui.actions.yes_delete')}
                        onConfirm={() => router.delete(`/admin/extras/${extra.id}`)}
                        trigger={
                            <Button variant="danger">
                                <Trash2 size={15} strokeWidth={1.8} /> {t('ui.actions.delete')}
                            </Button>
                        }
                    />
                }
            />
            <ExtraForm data={data} setData={setData} errors={errors} {...options} footer={<FormFooter cancelHref="/admin/extras" processing={processing} submitLabel={t('ui.actions.save_changes')} />} />
        </form>
    );
}

ExtrasEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
