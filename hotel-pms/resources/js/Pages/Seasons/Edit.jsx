import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import SeasonForm, { initialPrices } from './Form';

export default function SeasonsEdit({ season, plans, currency }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        name: season.name ?? '',
        first_night: season.first_night ?? '',
        last_night: season.last_night ?? '',
        is_active: Boolean(season.is_active),
        prices: initialPrices(plans),
    });

    const submit = (e) => {
        e.preventDefault();
        put(`/admin/seasons/${season.id}`);
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={season.name} />
            <PageHeader
                title={season.name}
                status={t('ui.seasons.edit_status')}
                primaryAction={
                    <ConfirmDialog
                        title={t('ui.seasons.delete.title')}
                        message={t('ui.seasons.delete.message', { name: season.name })}
                        confirmLabel={t('ui.actions.yes_delete')}
                        onConfirm={() => router.delete(`/admin/seasons/${season.id}`)}
                        trigger={
                            <Button variant="danger">
                                <Trash2 size={15} strokeWidth={1.8} /> {t('ui.actions.delete')}
                            </Button>
                        }
                    />
                }
            />
            <SeasonForm
                data={data}
                setData={setData}
                errors={errors}
                plans={plans}
                currency={currency}
                footer={<FormFooter cancelHref="/admin/seasons" processing={processing} submitLabel={t('ui.actions.save_changes')} />}
            />
        </form>
    );
}

SeasonsEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
