import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, UserCheck, UserX } from 'lucide-react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import UserForm from './Form';

export default function UsersEdit({ user, roleOptions, isSelf, canDeactivate }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        name: user.name ?? '',
        email: user.email ?? '',
        roles: user.roles ?? [],
    });

    const submit = (e) => {
        e.preventDefault();
        put(`/admin/users/${user.id}`);
    };

    const actions = (
        <>
            {user.status !== 'inactive' ? (
                <ConfirmDialog
                    title={t('ui.users.password_link.title')}
                    message={t('ui.users.password_link.message', { name: user.name })}
                    confirmLabel={t('ui.users.password_link.confirm')}
                    confirmVariant="primary"
                    onConfirm={() => router.post(`/admin/users/${user.id}/password-link`, {}, { preserveScroll: true })}
                    trigger={
                        <Button variant="ghost">
                            <KeyRound size={15} strokeWidth={1.8} /> {t('ui.users.password_link.action')}
                        </Button>
                    }
                />
            ) : null}
            {user.status === 'inactive' ? (
                <ConfirmDialog
                    title={t('ui.users.reactivate.title')}
                    message={t('ui.users.reactivate.message', { name: user.name })}
                    confirmLabel={t('ui.users.reactivate.confirm')}
                    confirmVariant="primary"
                    onConfirm={() => router.patch(`/admin/users/${user.id}/reactivate`, {}, { preserveScroll: true })}
                    trigger={
                        <Button variant="ghost">
                            <UserCheck size={15} strokeWidth={1.8} /> {t('ui.users.reactivate.action')}
                        </Button>
                    }
                />
            ) : canDeactivate ? (
                <ConfirmDialog
                    title={t('ui.users.deactivate.title')}
                    message={t('ui.users.deactivate.message', { name: user.name })}
                    confirmLabel={t('ui.users.deactivate.confirm')}
                    onConfirm={() => router.patch(`/admin/users/${user.id}/deactivate`, {}, { preserveScroll: true })}
                    trigger={
                        <Button variant="danger">
                            <UserX size={15} strokeWidth={1.8} /> {t('ui.users.deactivate.action')}
                        </Button>
                    }
                />
            ) : null}
        </>
    );

    return (
        <form onSubmit={submit} noValidate>
            <Head title={user.name} />
            <PageHeader title={user.name} status={t('ui.users.edit_status')} subtitle={user.email} primaryAction={actions} />
            <UserForm
                data={data}
                setData={setData}
                errors={errors}
                roleOptions={roleOptions}
                isEdit
                isSelf={isSelf}
                status={user.status}
                footer={<FormFooter cancelHref="/admin/users" processing={processing} submitLabel={t('ui.actions.save_changes')} />}
            />
        </form>
    );
}

UsersEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
