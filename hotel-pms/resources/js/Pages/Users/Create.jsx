import { Head, useForm } from '@inertiajs/react';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import UserForm from './Form';

export default function UsersCreate({ roleOptions, passwordMin }) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        roles: ['receptionist'],
        onboarding: 'invitation',
        temporary_password: '',
    });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/users');
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={t('ui.users.new')} />
            <PageHeader title={t('ui.users.new')} status={t('ui.users.create_status')} />
            <UserForm
                data={data}
                setData={setData}
                errors={errors}
                roleOptions={roleOptions}
                passwordMin={passwordMin}
                footer={<FormFooter cancelHref="/admin/users" processing={processing} submitLabel={t('ui.users.save')} />}
            />
        </form>
    );
}

UsersCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
