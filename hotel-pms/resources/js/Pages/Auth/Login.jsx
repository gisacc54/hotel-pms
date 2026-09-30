import { Link, useForm } from '@inertiajs/react';
import { LoaderCircle, LogIn } from 'lucide-react';
import AuthCard, { AuthFlash } from '../../Components/AuthCard';
import Button from '../../Components/Button';
import { Field } from '../../Components/Field';
import PasswordInput from '../../Components/PasswordInput';
import { useT } from '../../lib/i18n';

export default function Login() {
    const t = useT();
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
    });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/login', { onFinish: () => reset('password') });
    };

    return (
        <AuthCard
            title={t('ui.auth.login_title')}
            subtitle={t('ui.auth.login_subtitle')}
            footer={
                <Link href="/admin/forgot-password" className="link-btn">
                    {t('ui.auth.forgot_link')}
                </Link>
            }
        >
            {/* Wrong password, inactive account and throttling are all reported on `email`. */}
            {errors.email ? <AuthFlash tone="err">{errors.email}</AuthFlash> : null}
            <form onSubmit={submit} className="auth-form" noValidate>
                <Field label={t('ui.auth.email')} required>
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
                <Field label={t('ui.auth.password')} error={errors.password} required>
                    {(id, aria) => (
                        <PasswordInput
                            id={id}
                            aria={aria}
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            autoComplete="current-password"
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
                    {processing ? <LoaderCircle size={15} className="spin" /> : <LogIn size={15} />}
                    {t('ui.auth.log_in')}
                </Button>
            </form>
        </AuthCard>
    );
}
