import { Field, Switch } from '../../Components/Field';
import FormSection from '../../Components/FormSection';
import StatusBadge from '../../Components/StatusBadge';
import { useT } from '../../lib/i18n';

// Numbers travel as strings in the form (inputs are strings) and are validated as integers on the server.
function NumberField({ name, label, hint, required = false, data, setData, errors, limits }) {
    return (
        <Field label={label} error={errors[name]} hint={hint} required={required}>
            {(id, aria) => (
                <input
                    id={id}
                    type="number"
                    inputMode="numeric"
                    min={limits?.[name]?.min}
                    max={limits?.[name]?.max}
                    step={1}
                    value={data[name]}
                    onChange={(e) => setData(name, e.target.value)}
                    {...aria}
                />
            )}
        </Field>
    );
}

/** Shared by Create and Edit (FR-2.2). */
export default function RoomTypeForm({ data, setData, errors, limits, footer = null }) {
    const t = useT();
    const numberProps = { data, setData, errors, limits };

    return (
        <div className="form-grid">
            <section className="card form-card">
                <FormSection num="01" title={t('ui.room_types.sections.details.title')} description={t('ui.room_types.sections.details.description')}>
                    <Field label={t('ui.room_types.fields.name')} error={errors.name} required>
                        {(id, aria) => (
                            <input
                                id={id}
                                value={data.name}
                                maxLength={100}
                                autoFocus
                                onChange={(e) => setData('name', e.target.value)}
                                placeholder={t('ui.room_types.placeholders.name')}
                                {...aria}
                            />
                        )}
                    </Field>
                    <Field label={t('ui.room_types.fields.code')} error={errors.code} hint={t('ui.room_types.hints.code')} required>
                        {(id, aria) => (
                            <input
                                id={id}
                                value={data.code}
                                maxLength={10}
                                onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                placeholder={t('ui.room_types.placeholders.code')}
                                style={{ fontFamily: 'var(--f-mono)' }}
                                {...aria}
                            />
                        )}
                    </Field>
                    <Field label={t('ui.room_types.fields.description')} error={errors.description} full>
                        {(id, aria) => (
                            <textarea
                                id={id}
                                rows={3}
                                maxLength={2000}
                                value={data.description ?? ''}
                                onChange={(e) => setData('description', e.target.value)}
                                {...aria}
                            />
                        )}
                    </Field>
                </FormSection>

                <FormSection num="02" title={t('ui.room_types.sections.occupancy.title')} description={t('ui.room_types.sections.occupancy.description')}>
                    <NumberField name="max_adults" label={t('ui.room_types.fields.max_adults')} required {...numberProps} />
                    <NumberField name="max_children" label={t('ui.room_types.fields.max_children')} required {...numberProps} />
                    <NumberField
                        name="max_infants"
                        label={t('ui.room_types.fields.max_infants')}
                        hint={t('ui.room_types.hints.max_infants')}
                        required
                        {...numberProps}
                    />
                    <Field label={t('ui.room_types.fields.bed_setup')} error={errors.bed_setup}>
                        {(id, aria) => (
                            <input
                                id={id}
                                value={data.bed_setup ?? ''}
                                maxLength={255}
                                onChange={(e) => setData('bed_setup', e.target.value)}
                                placeholder={t('ui.room_types.placeholders.bed_setup')}
                                {...aria}
                            />
                        )}
                    </Field>
                </FormSection>

                <FormSection num="03" title={t('ui.room_types.sections.display.title')} description={t('ui.room_types.sections.display.description')}>
                    <NumberField
                        name="sort_order"
                        label={t('ui.room_types.fields.sort_order')}
                        hint={t('ui.room_types.hints.sort_order')}
                        required
                        {...numberProps}
                    />
                    <Field label={t('ui.room_types.fields.is_active')} error={errors.is_active} hint={t('ui.room_types.hints.is_active')} full>
                        {(id) => (
                            <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                                <Switch id={id} checked={Boolean(data.is_active)} onChange={(value) => setData('is_active', value)} />
                                <StatusBadge value={Boolean(data.is_active)} map="active" />
                            </div>
                        )}
                    </Field>
                </FormSection>
                {footer}
            </section>

            <aside className="form-aside">
                <div className="card preview-card">
                    <div className="preview-eyebrow">{t('ui.room_types.preview.eyebrow')}</div>
                    <div className="preview-name">{data.name || t('ui.room_types.preview.unnamed')}</div>
                    <div className="preview-code">{data.code || t('ui.room_types.preview.no_code')}</div>
                    <div className="preview-divider" />
                    <div className="preview-row">
                        <span>{t('ui.room_types.fields.max_adults')}</span>
                        <b>{data.max_adults || '—'}</b>
                    </div>
                    <div className="preview-row">
                        <span>{t('ui.room_types.fields.max_children')}</span>
                        <b>{data.max_children || '0'}</b>
                    </div>
                    <div className="preview-row">
                        <span>{t('ui.room_types.fields.max_infants')}</span>
                        <b>{data.max_infants || '0'}</b>
                    </div>
                    <div className="preview-row">
                        <span>{t('ui.room_types.fields.bed_setup')}</span>
                        <b>{data.bed_setup || '—'}</b>
                    </div>
                    <div className="preview-row">
                        <span>{t('ui.room_types.fields.status')}</span>
                        <b>
                            <StatusBadge value={Boolean(data.is_active)} map="active" />
                        </b>
                    </div>
                    <div className="preview-foot">{t('ui.room_types.preview.foot')}</div>
                </div>
            </aside>
        </div>
    );
}
