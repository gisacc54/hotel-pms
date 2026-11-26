import { Head, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Hotel, ImageUp, LoaderCircle, Lock, Trash2, TriangleAlert } from 'lucide-react';
import { useMemo } from 'react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import { Field } from '../../Components/Field';
import FormFooter from '../../Components/FormFooter';
import { ChipsField, TextAreaField } from '../../Components/FormFields';
import FormSection from '../../Components/FormSection';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

// "Africa/Dar_es_Salaam" → group "Africa"; zones without a region (UTC) go under "Other".
function groupTimezones(timezones) {
    const groups = new Map();

    timezones.forEach((zone) => {
        const region = zone.includes('/') ? zone.split('/')[0] : 'Other';
        groups.set(region, [...(groups.get(region) ?? []), zone]);
    });

    return [...groups.entries()];
}

function TextField({ name, label, data, setData, errors, required = false, full = false, type = 'text', hint, ...rest }) {
    return (
        <Field label={label} error={errors[name]} hint={hint} required={required} full={full}>
            {(id, aria) => (
                <input id={id} type={type} value={data[name] ?? ''} onChange={(e) => setData(name, e.target.value)} {...aria} {...rest} />
            )}
        </Field>
    );
}

function LogoCard({ logoUrl }) {
    const t = useT();
    const { data, setData, post, processing, errors, reset } = useForm({ logo: null });

    const upload = (e) => {
        e.preventDefault();
        post('/admin/settings/hotel/logo', { forceFormData: true, preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form className="card preview-card" onSubmit={upload} noValidate>
            <div className="preview-eyebrow">{t('ui.hotel_settings.logo.title')}</div>
            <div style={{ display: 'grid', placeItems: 'center', padding: '12px 0 16px' }}>
                {logoUrl ? (
                    <img src={logoUrl} alt="" style={{ maxWidth: '100%', maxHeight: 96, objectFit: 'contain', background: '#fff', borderRadius: 8, padding: 6 }} />
                ) : (
                    <span className="brand-mark" aria-hidden="true" style={{ width: 56, height: 56, borderRadius: 14 }}>
                        <Hotel size={26} strokeWidth={1.6} />
                    </span>
                )}
            </div>
            <Field label={t('ui.hotel_settings.logo.file')} error={errors.logo} hint={t('ui.hotel_settings.logo.hint')} full>
                {(id, aria) => (
                    <input
                        id={id}
                        type="file"
                        className="file-input"
                        accept="image/png,image/jpeg,image/webp"
                        onChange={(e) => setData('logo', e.target.files?.[0] ?? null)}
                        {...aria}
                    />
                )}
            </Field>
            <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end', marginTop: 12 }}>
                {logoUrl ? (
                    <ConfirmDialog
                        title={t('ui.hotel_settings.logo.remove_title')}
                        message={t('ui.hotel_settings.logo.remove_message')}
                        confirmLabel={t('ui.hotel_settings.logo.remove')}
                        onConfirm={() => router.delete('/admin/settings/hotel/logo', { preserveScroll: true })}
                        trigger={
                            <Button variant="ghost">
                                <Trash2 size={15} strokeWidth={1.8} /> {t('ui.hotel_settings.logo.remove')}
                            </Button>
                        }
                    />
                ) : null}
                <Button variant="primary" type="submit" disabled={processing || !data.logo}>
                    <ImageUp size={15} strokeWidth={1.8} /> {t('ui.hotel_settings.logo.upload')}
                </Button>
            </div>
        </form>
    );
}

export default function HotelSettings({ settings, options, limits }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        name: settings.name ?? '',
        email: settings.email ?? '',
        phone: settings.phone ?? '',
        website: settings.website ?? '',
        tax_number: settings.tax_number ?? '',
        address: settings.address ?? '',
        city: settings.city ?? '',
        state_region: settings.state_region ?? '',
        postal_code: settings.postal_code ?? '',
        country_code: settings.country_code ?? '',
        timezone: settings.timezone ?? '',
        currency: settings.currency ?? '',
        locale: settings.locale ?? '',
        check_in_time: settings.check_in_time ?? '14:00',
        check_out_time: settings.check_out_time ?? '11:00',
        session_timeout_minutes: String(settings.session_timeout_minutes ?? ''),
        weekend_nights: settings.weekend_nights ?? [5, 6],
        invoice_number_format: settings.invoice_number_format ?? 'INV-{year}-{n}',
        receipt_number_format: settings.receipt_number_format ?? 'RCT-{year}-{n}',
        credit_note_number_format: settings.credit_note_number_format ?? 'CN-{year}-{n}',
        document_footer: settings.document_footer ?? '',
        second_currency: settings.second_currency ?? '',
        exchange_rate: settings.exchange_rate ? String(settings.exchange_rate).replace(/\.?0+$/, '') : '',
        discount_limit_percent: settings.discount_limit_percent ? String(settings.discount_limit_percent).replace(/\.?0+$/, '') : '0',
    });
    // "INV-{year}-{n}" → "INV-2026-00001": what the next document number looks like.
    const example = (format) => format.replaceAll('{year}', String(new Date().getFullYear())).replaceAll('{n}', '00001');
    const fmt = useFormat();
    const timezoneGroups = useMemo(() => groupTimezones(options.timezones), [options.timezones]);
    const fieldProps = { data, setData, errors };
    // Contact fields the "Hotel profile" setup step still needs (as saved), each hinted until filled in.
    const missing = settings.profile_missing ?? [];
    const missingLabels = new Intl.ListFormat(fmt.locale, { type: 'conjunction' }).format(missing.map((field) => t(`ui.hotel_settings.fields.${field}`)));
    const requiredHint = (field) => (missing.includes(field) && !data[field]?.trim() ? t('ui.hotel_settings.hints.profile_required') : undefined);

    const submit = (e) => {
        e.preventDefault();
        put('/admin/settings/hotel', { preserveScroll: true });
    };

    return (
        <>
            <Head title={t('ui.hotel_settings.title')} />
            <PageHeader
                title={t('ui.hotel_settings.title')}
                subtitle={t('ui.hotel_settings.subtitle')}
                primaryAction={
                    <>
                        <Button variant="ghost" href="/admin">
                            <ArrowLeft size={15} strokeWidth={1.8} /> {t('ui.actions.back')}
                        </Button>
                        <Button variant="primary" type="submit" form="hotel-settings-form" disabled={processing} className={processing ? 'is-loading' : ''}>
                            {processing ? <LoaderCircle size={15} className="spin" /> : <Check size={15} strokeWidth={1.8} />} {t('ui.actions.save_changes')}
                        </Button>
                    </>
                }
            />
            {missing.length > 0 ? (
                <div className="callout callout-warn" role="status">
                    <div className="callout-eyebrow">
                        <TriangleAlert size={14} strokeWidth={1.8} /> {t('ui.hotel_settings.incomplete.title')}
                    </div>
                    <p>{t('ui.hotel_settings.incomplete.text', { fields: missingLabels })}</p>
                </div>
            ) : null}
            <div className="form-grid">
                <form id="hotel-settings-form" onSubmit={submit} className="card form-card" noValidate>
                    <FormSection num="01" title={t('ui.hotel_settings.sections.profile.title')} description={t('ui.hotel_settings.sections.profile.description')}>
                        <TextField name="name" label={t('ui.hotel_settings.fields.name')} required maxLength={255} {...fieldProps} />
                        <TextField name="email" type="email" label={t('ui.hotel_settings.fields.email')} hint={requiredHint('email')} maxLength={255} {...fieldProps} />
                        <TextField name="phone" type="tel" label={t('ui.hotel_settings.fields.phone')} hint={requiredHint('phone')} maxLength={32} {...fieldProps} />
                        <TextField name="website" type="url" label={t('ui.hotel_settings.fields.website')} placeholder="https://" maxLength={255} {...fieldProps} />
                        <TextField
                            name="tax_number"
                            label={t('ui.hotel_settings.fields.tax_number')}
                            hint={t('ui.hotel_settings.hints.tax_number')}
                            maxLength={64}
                            {...fieldProps}
                        />
                    </FormSection>

                    <FormSection num="02" title={t('ui.hotel_settings.sections.address.title')} description={t('ui.hotel_settings.sections.address.description')}>
                        <TextField name="address" label={t('ui.hotel_settings.fields.address')} hint={requiredHint('address')} full maxLength={255} {...fieldProps} />
                        <TextField name="city" label={t('ui.hotel_settings.fields.city')} maxLength={100} {...fieldProps} />
                        <TextField name="state_region" label={t('ui.hotel_settings.fields.state_region')} maxLength={100} {...fieldProps} />
                        <TextField name="postal_code" label={t('ui.hotel_settings.fields.postal_code')} maxLength={32} {...fieldProps} />
                        <Field label={t('ui.hotel_settings.fields.country_code')} error={errors.country_code}>
                            {(id, aria) => (
                                <select id={id} value={data.country_code} onChange={(e) => setData('country_code', e.target.value)} {...aria}>
                                    <option value="">{t('ui.hotel_settings.placeholders.country')}</option>
                                    {options.countries.map((country) => (
                                        <option key={country.value} value={country.value}>
                                            {country.label}
                                        </option>
                                    ))}
                                </select>
                            )}
                        </Field>
                    </FormSection>

                    <FormSection num="03" title={t('ui.hotel_settings.sections.operations.title')} description={t('ui.hotel_settings.sections.operations.description')}>
                        <Field label={t('ui.hotel_settings.fields.timezone')} error={errors.timezone} hint={t('ui.hotel_settings.hints.timezone')} required>
                            {(id, aria) => (
                                <select id={id} value={data.timezone} onChange={(e) => setData('timezone', e.target.value)} {...aria}>
                                    {timezoneGroups.map(([region, zones]) => (
                                        <optgroup key={region} label={region}>
                                            {zones.map((zone) => (
                                                <option key={zone} value={zone}>
                                                    {zone.replace(/_/g, ' ')}
                                                </option>
                                            ))}
                                        </optgroup>
                                    ))}
                                </select>
                            )}
                        </Field>
                        <Field
                            label={t('ui.hotel_settings.fields.currency')}
                            error={errors.currency}
                            hint={settings.currency_locked ? t('ui.hotel_settings.hints.currency_locked') : t('ui.hotel_settings.hints.currency')}
                            required
                        >
                            {(id, aria) => (
                                <select
                                    id={id}
                                    value={data.currency}
                                    disabled={settings.currency_locked}
                                    onChange={(e) => setData('currency', e.target.value)}
                                    {...aria}
                                >
                                    {options.currencies.map((currency) => (
                                        <option key={currency.value} value={currency.value}>
                                            {currency.label}
                                        </option>
                                    ))}
                                </select>
                            )}
                        </Field>
                        <Field label={t('ui.hotel_settings.fields.locale')} error={errors.locale} hint={t('ui.hotel_settings.hints.locale')} required>
                            {(id, aria) => (
                                <select id={id} value={data.locale} onChange={(e) => setData('locale', e.target.value)} {...aria}>
                                    {options.locales.map((locale) => (
                                        <option key={locale} value={locale}>
                                            {locale}
                                        </option>
                                    ))}
                                </select>
                            )}
                        </Field>
                        <TextField name="check_in_time" type="time" label={t('ui.hotel_settings.fields.check_in_time')} required {...fieldProps} />
                        <TextField name="check_out_time" type="time" label={t('ui.hotel_settings.fields.check_out_time')} required {...fieldProps} />
                        <ChipsField
                            name="weekend_nights"
                            label={t('ui.hotel_settings.fields.weekend_nights')}
                            hint={t('ui.hotel_settings.hints.weekend_nights')}
                            options={[1, 2, 3, 4, 5, 6, 7].map((day) => ({ value: day, label: t(`ui.weekdays.${day}`) }))}
                            {...fieldProps}
                        />
                    </FormSection>

                    <FormSection num="04" title={t('ui.hotel_settings.sections.billing.title')} description={t('ui.hotel_settings.sections.billing.description')}>
                        {['invoice', 'receipt', 'credit_note'].map((type) => (
                            <TextField
                                key={type}
                                name={`${type}_number_format`}
                                label={t(`ui.hotel_settings.fields.${type}_number_format`)}
                                hint={t('ui.hotel_settings.hints.number_format', { example: example(data[`${type}_number_format`]) })}
                                required
                                maxLength={30}
                                {...fieldProps}
                            />
                        ))}
                        <TextField
                            name="discount_limit_percent"
                            label={t('ui.hotel_settings.fields.discount_limit_percent')}
                            hint={t('ui.hotel_settings.hints.discount_limit')}
                            inputMode="decimal"
                            required
                            {...fieldProps}
                        />
                        <Field label={t('ui.hotel_settings.fields.second_currency')} error={errors.second_currency} hint={t('ui.hotel_settings.hints.second_currency')}>
                            {(id, aria) => (
                                <select id={id} value={data.second_currency} onChange={(e) => setData('second_currency', e.target.value)} {...aria}>
                                    <option value="">{t('ui.hotel_settings.placeholders.no_second_currency')}</option>
                                    {options.currencies.filter((currency) => currency.value !== data.currency).map((currency) => (
                                        <option key={currency.value} value={currency.value}>
                                            {currency.label}
                                        </option>
                                    ))}
                                </select>
                            )}
                        </Field>
                        {data.second_currency ? (
                            <TextField
                                name="exchange_rate"
                                label={t('ui.hotel_settings.fields.exchange_rate', { second: data.second_currency, main: data.currency })}
                                hint={t('ui.hotel_settings.hints.exchange_rate', { second: data.second_currency, main: data.currency })}
                                inputMode="decimal"
                                required
                                {...fieldProps}
                            />
                        ) : null}
                        <TextAreaField name="document_footer" label={t('ui.hotel_settings.fields.document_footer')} hint={t('ui.hotel_settings.hints.document_footer')} rows={3} maxLength={500} {...fieldProps} />
                    </FormSection>

                    <FormSection num="05" title={t('ui.hotel_settings.sections.security.title')} description={t('ui.hotel_settings.sections.security.description')}>
                        <TextField
                            name="session_timeout_minutes"
                            type="number"
                            inputMode="numeric"
                            min={limits.session_timeout_min}
                            max={limits.session_timeout_max}
                            step={1}
                            label={t('ui.hotel_settings.fields.session_timeout_minutes')}
                            hint={t('ui.hotel_settings.hints.session_timeout', { min: limits.session_timeout_min, max: limits.session_timeout_max })}
                            required
                            {...fieldProps}
                        />
                    </FormSection>
                    <FormFooter processing={processing} cancelHref="/admin" submitLabel={t('ui.actions.save_changes')} />
                </form>

                <aside className="form-aside">
                    <LogoCard logoUrl={settings.logo_url} />
                    <div className="card preview-card" style={{ marginTop: 16 }}>
                        <div className="preview-eyebrow">{t('ui.hotel_settings.channex.title')}</div>
                        <div className="preview-row">
                            <span>{t('ui.hotel_settings.channex.property')}</span>
                            <b className="mono">{settings.channex_property_id ?? t('ui.hotel_settings.channex.not_connected')}</b>
                        </div>
                        {settings.currency_locked ? (
                            <div className="preview-foot">
                                <Lock size={12} strokeWidth={1.8} /> {t('ui.hotel_settings.hints.currency_locked')}
                            </div>
                        ) : (
                            <div className="preview-foot">{t('ui.hotel_settings.channex.foot')}</div>
                        )}
                    </div>
                </aside>
            </div>
        </>
    );
}

HotelSettings.layout = (page) => <AdminLayout>{page}</AdminLayout>;
