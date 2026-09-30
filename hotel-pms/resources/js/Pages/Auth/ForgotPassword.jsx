import { Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Mail } from 'lucide-react';
import AuthCard from '../../Components/AuthCard';
import Button from '../../Components/Button';
import { Field } from '../../Components/Field';
import { useT } from '../../lib/i18n';

export default function ForgotPassword() {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/forgot-password');
    };

    return (
        <AuthCard
            title={t('ui.auth.forgot_title')}
            subtitle={t('ui.auth.forgot_subtitle')}
            footer={
                <Link href="/admin/login" className="link-btn">
                    {t('ui.auth.back_to_login')}
                </Link>
            }
        >
            <form onSubmit={submit} className="auth-form" noValidate>
                <Field label={t('ui.auth.email')} error={errors.email} required>
                    {(id, aria) => (
                        <input
                            id={id}
                            type="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            autoComplete="username"
                            autoFocus
                            {...aria}
                        />
                    )}
                </Field>
                <Button
                    variant="primary"
                    type="submit"
                    disabled={processing}
                    className={processing ? 'is-loading' : ''}
                    style={{ width: '100%', justifyContent: 'center' }}
                >
                    {processing ? <LoaderCircle size={15} className="spin" /> : <Mail size={15} />}
                    {t('ui.auth.send_link')}
                </Button>
            </form>
        </AuthCard>
    );
}
