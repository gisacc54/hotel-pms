import { Head, useForm } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { Field } from '../../Components/Field';
import FormFooter from '../../Components/FormFooter';
import FormSection from '../../Components/FormSection';
import PageHeader from '../../Components/PageHeader';
import PasswordInput from '../../Components/PasswordInput';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { initials } from '../../lib/format';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

export default function ProfileShow({ account, passwordMin }) {
    const t = useT();
    const fmt = useFormat();
    const { data, setData, put, processing, errors, reset } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (e) => {
        e.preventDefault();
        put('/admin/profile/password', { preserveScroll: true, onFinish: () => reset() });
    };

    return (
        <>
            <Head title={t('ui.profile.title')} />
            <PageHeader title={t('ui.profile.title')} subtitle={t('ui.profile.subtitle')} />

            {account.must_change_password ? (
                <div className="callout callout-warn" role="alert">
                    <div className="callout-eyebrow">
                        <TriangleAlert size={14} strokeWidth={1.8} /> {t('ui.profile.must_change.title')}
                    </div>
                    <p>{t('ui.profile.must_change.text')}</p>
                </div>
            ) : null}

            <div className="form-grid">
                <form onSubmit={submit} className="card form-card" noValidate>
                    <FormSection num="01" title={t('ui.profile.password.title')} description={t('ui.profile.password.description')}>
                        <Field label={t('ui.profile.password.current')} error={errors.current_password} required full>
                            {(id, aria) => (
                                <PasswordInput
                                    id={id}
                                    aria={aria}
                                    value={data.current_password}
                                    onChange={(e) => setData('current_password', e.target.value)}
                                    autoComplete="current-password"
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
                    </FormSection>
                    <FormFooter processing={processing} cancelHref="/admin" submitLabel={t('ui.profile.password.submit')} />
                </form>

                <aside className="form-aside">
                    <div className="card preview-card">
                        <div className="preview-eyebrow">{t('ui.profile.account')}</div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 12, margin: '8px 0 12px' }}>
                            <span className="avatar-lg" style={{ flex: '0 0 44px' }}>
                                {initials(account.name)}
                            </span>
                            <div style={{ minWidth: 0 }}>
                                <div className="preview-name" style={{ fontSize: 16 }}>
                                    {account.name}
                                </div>
                                <div className="preview-code" style={{ marginTop: 0 }}>
                                    {account.email}
                                </div>
                            </div>
                        </div>
                        <div className="preview-divider" />
                        <div className="preview-row">
                            <span>{t('ui.profile.roles')}</span>
                            <b style={{ display: 'flex', gap: 4, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
                                {account.roles.map((role) => (
                                    <StatusBadge key={role.value} value={role.value} map="role" label={role.label} />
                                ))}
                            </b>
                        </div>
                        <div className="preview-row">
                            <span>{t('ui.profile.last_login')}</span>
                            <b>{fmt.dateTime(account.last_login_at)}</b>
                        </div>
                        <div className="preview-row">
                            <span>{t('ui.profile.password_changed')}</span>
                            <b>{fmt.dateTime(account.password_changed_at)}</b>
                        </div>
                        <div className="preview-foot">{t('ui.profile.foot')}</div>
                    </div>
                </aside>
            </div>
        </>
    );
}

ProfileShow.layout = (page) => <AdminLayout>{page}</AdminLayout>;
