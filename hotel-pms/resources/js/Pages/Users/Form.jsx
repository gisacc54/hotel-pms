import { Field } from '../../Components/Field';
import FormSection from '../../Components/FormSection';
import PasswordInput from '../../Components/PasswordInput';
import StatusBadge from '../../Components/StatusBadge';
import { initials } from '../../lib/format';
import { useT } from '../../lib/i18n';

const ONBOARDING = ['invitation', 'temporary_password'];

/** Shared by Create and Edit (FR-1.3, FR-1.4). Onboarding is only chosen when creating. */
export default function UserForm({ data, setData, errors, roleOptions, isEdit = false, isSelf = false, passwordMin = 10, status = null, footer = null }) {
    const t = useT();

    const toggleRole = (value) => {
        const next = data.roles.includes(value) ? data.roles.filter((role) => role !== value) : [...data.roles, value];
        setData('roles', next);
    };

    const rolesError = errors.roles ?? Object.entries(errors).find(([key]) => key.startsWith('roles.'))?.[1];

    return (
        <div className="form-grid">
            <section className="card form-card">
                <FormSection num="01" title={t('ui.users.sections.account.title')} description={t('ui.users.sections.account.description')}>
                    <Field label={t('ui.users.fields.name')} error={errors.name} required>
                        {(id, aria) => (
                            <input
                                id={id}
                                value={data.name}
                                maxLength={255}
                                autoFocus={!isEdit}
                                onChange={(e) => setData('name', e.target.value)}
                                placeholder={t('ui.users.placeholders.name')}
                                autoComplete="off"
                                {...aria}
                            />
                        )}
                    </Field>
                    <Field label={t('ui.users.fields.email')} error={errors.email} hint={t('ui.users.hints.email')} required>
                        {(id, aria) => (
                            <input
                                id={id}
                                type="email"
                                value={data.email}
                                maxLength={254}
                                onChange={(e) => setData('email', e.target.value)}
                                placeholder={t('ui.users.placeholders.email')}
                                autoComplete="off"
                                {...aria}
                            />
                        )}
                    </Field>
                </FormSection>

                <FormSection num="02" title={t('ui.users.sections.roles.title')} description={t('ui.users.sections.roles.description')}>
                    <Field label={t('ui.users.fields.roles')} error={rolesError} hint={isSelf ? t('ui.users.hints.own_roles') : t('ui.users.hints.roles')} required full>
                        <div role="group" aria-label={t('ui.users.fields.roles')} style={{ display: 'flex', flexWrap: 'wrap', gap: 8 }}>
                            {roleOptions.map((role) => {
                                const selected = data.roles.includes(role.value);

                                return (
                                    <button
                                        key={role.value}
                                        type="button"
                                        className={`chip-toggle${selected ? ' is-on' : ''}`}
                                        aria-pressed={selected}
                                        onClick={() => toggleRole(role.value)}
                                    >
                                        {role.label}
                                    </button>
                                );
                            })}
                        </div>
                    </Field>
                </FormSection>

                {isEdit ? null : (
                    <FormSection num="03" title={t('ui.users.sections.onboarding.title')} description={t('ui.users.sections.onboarding.description')}>
                        <Field label={t('ui.users.fields.onboarding')} error={errors.onboarding} full>
                            <div role="radiogroup" style={{ display: 'grid', gap: 8 }}>
                                {ONBOARDING.map((option) => (
                                    <label key={option} style={{ display: 'flex', alignItems: 'flex-start', gap: 10, fontSize: 13, color: 'var(--ink-2)', cursor: 'pointer' }}>
                                        <input
                                            type="radio"
                                            name="onboarding"
                                            value={option}
                                            checked={data.onboarding === option}
                                            onChange={() => setData('onboarding', option)}
                                            style={{ marginTop: 3, accentColor: 'var(--g-600)' }}
                                        />
                                        <span>
                                            <b style={{ color: 'var(--ink)' }}>{t(`ui.users.onboarding.${option}.title`)}</b>
                                            <br />
                                            {t(`ui.users.onboarding.${option}.text`)}
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </Field>
                        {data.onboarding === 'temporary_password' ? (
                            <Field
                                label={t('ui.users.fields.temporary_password')}
                                error={errors.temporary_password}
                                hint={t('ui.auth.password_hint', { min: passwordMin })}
                                required
                                full
                            >
                                {(id, aria) => (
                                    <PasswordInput
                                        id={id}
                                        aria={aria}
                                        value={data.temporary_password}
                                        onChange={(e) => setData('temporary_password', e.target.value)}
                                        autoComplete="new-password"
                                    />
                                )}
                            </Field>
                        ) : null}
                    </FormSection>
                )}
                {footer}
            </section>

            <aside className="form-aside">
                <div className="card preview-card">
                    <div className="preview-eyebrow">{t('ui.users.preview.eyebrow')}</div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 12, margin: '8px 0 12px' }}>
                        <span className="avatar-lg" style={{ flex: '0 0 44px' }}>
                            {initials(data.name)}
                        </span>
                        <div style={{ minWidth: 0 }}>
                            <div className="preview-name" style={{ fontSize: 16 }}>
                                {data.name || t('ui.users.preview.unnamed')}
                            </div>
                            <div className="preview-code" style={{ marginTop: 0 }}>
                                {data.email || t('ui.users.preview.no_email')}
                            </div>
                        </div>
                    </div>
                    <div className="preview-divider" />
                    <div className="preview-row">
                        <span>{t('ui.users.fields.roles')}</span>
                        <b style={{ display: 'flex', gap: 4, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
                            {data.roles.length === 0
                                ? '—'
                                : roleOptions
                                      .filter((role) => data.roles.includes(role.value))
                                      .map((role) => <StatusBadge key={role.value} value={role.value} map="role" label={role.label} />)}
                        </b>
                    </div>
                    {status ? (
                        <div className="preview-row">
                            <span>{t('ui.users.fields.status')}</span>
                            <b>
                                <StatusBadge value={status} map="user_status" />
                            </b>
                        </div>
                    ) : null}
                    <div className="preview-foot">{t('ui.users.preview.foot')}</div>
                </div>
            </aside>
        </div>
    );
}
