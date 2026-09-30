import { Link, useForm } from '@inertiajs/react';
import { KeyRound, LoaderCircle } from 'lucide-react';
import AuthCard from '../../Components/AuthCard';
import Button from '../../Components/Button';
import { Field } from '../../Components/Field';
import PasswordInput from '../../Components/PasswordInput';
import { useT } from '../../lib/i18n';

/**
 * Choose a password from an emailed link: a password reset (mode "reset") or a staff
 * invitation (mode "invitation"). The server decides where the form posts (`submitUrl`),
 * because each mode uses its own token broker.
 */
export default function ResetPassword({ token, email, mode = 'reset', submitUrl, passwordMin = 10 }) {
    const t = useT();
    const isInvitation = mode === 'invitation';
    const { data, setData, post, processing, errors, reset } = useForm({
        token,
        email: email ?? '',
        password: '',
        password_confirmation: '',
    });

    const submit = (e) => {
        e.preventDefault();
        post(submitUrl, { onFinish: () => reset('password', 'password_confirmation') });
    };

    return (
        <AuthCard
            title={isInvitation ? t('ui.auth.invitation_title') : t('ui.auth.reset_title')}
            subtitle={isInvitation ? t('ui.auth.invitation_subtitle') : t('ui.auth.reset_subtitle')}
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
                            readOnly={isInvitation}
                            {...aria}
                        />
                    )}
                </Field>
                <Field
                    label={t('ui.auth.new_password')}
                    error={errors.password}
                    hint={t('ui.auth.password_hint', { min: passwordMin })}
                    required
                >
                    {(id, aria) => (
                        <PasswordInput
                            id={id}
                            aria={aria}
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            autoComplete="new-password"
                            autoFocus
                        />
                    )}
                </Field>
                <Field label={t('ui.auth.confirm_password')} error={errors.password_confirmation} required>
                    {(id, aria) => (
                        <PasswordInput
                            id={id}
                            aria={aria}
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                            autoComplete="new-password"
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
                    {processing ? <LoaderCircle size={15} className="spin" /> : <KeyRound size={15} />}
                    {isInvitation ? t('ui.auth.invitation_submit') : t('ui.auth.reset_submit')}
                </Button>
            </form>
        </AuthCard>
    );
}
