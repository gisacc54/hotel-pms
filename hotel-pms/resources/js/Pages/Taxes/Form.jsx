import FormSection from '../../Components/FormSection';
import { MoneyField, NumberField, RadioListField, SelectField, SwitchField, TextField } from '../../Components/FormFields';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

/** "18 % · included" / "1,500.00 per person per night · added on top". */
export function taxSummary(t, fmt, tax, currency, basisLabel) {
    const amount = tax.calculation === 'percent' ? `${fmt.decimal(String(tax.rate ?? '0').replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, ''))} %` : `${fmt.money(tax.amount ?? '0', currency)} ${basisLabel ?? ''}`.trim();

    return `${amount} · ${t(tax.is_inclusive ? 'ui.taxes.included' : 'ui.taxes.added')}`;
}

/** Tax or levy fields (FR-2.10), shared by Create and Edit. */
export default function TaxForm({ data, setData, errors, calculationOptions, basisOptions, currency, footer = null }) {
    const t = useT();
    const fmt = useFormat();
    const props = { data, setData, errors };
    const percent = data.calculation === 'percent';
    const basisLabel = basisOptions.find((option) => option.value === data.basis)?.label?.toLowerCase();

    return (
        <div className="form-grid">
            <section className="card form-card">
                <FormSection num="01" title={t('ui.taxes.sections.details.title')} description={t('ui.taxes.sections.details.description')}>
                    <TextField name="name" label={t('ui.taxes.fields.name')} placeholder={t('ui.taxes.placeholders.name')} maxLength={100} required autoFocus full {...props} />
                    <RadioListField name="calculation" label={t('ui.taxes.fields.calculation')} options={calculationOptions} {...props} />
                    {percent ? (
                        <NumberField name="rate" label={t('ui.taxes.fields.rate')} hint={t('ui.taxes.hints.rate')} min={0} max={100} step="any" required {...props} />
                    ) : (
                        <>
                            <MoneyField name="amount" label={t('ui.taxes.fields.amount')} currency={currency} required {...props} />
                            <SelectField name="basis" label={t('ui.taxes.fields.basis')} options={basisOptions} required {...props} />
                        </>
                    )}
                    <RadioListField
                        name="is_inclusive"
                        label={t('ui.taxes.fields.is_inclusive')}
                        options={[
                            { value: true, label: t('ui.taxes.inclusive.yes'), text: t('ui.taxes.inclusive.yes_text') },
                            { value: false, label: t('ui.taxes.inclusive.no'), text: t('ui.taxes.inclusive.no_text') },
                        ]}
                        {...props}
                    />
                </FormSection>
                <FormSection num="02" title={t('ui.taxes.sections.applies.title')} description={t('ui.taxes.sections.applies.description')}>
                    <SwitchField name="applies_to_rooms" label={t('ui.taxes.fields.applies_to_rooms')} full={false} {...props} />
                    {percent ? <SwitchField name="applies_to_extras" label={t('ui.taxes.fields.applies_to_extras')} hint={t('ui.taxes.hints.extras')} full={false} {...props} /> : null}
                    <NumberField name="sort_order" label={t('ui.taxes.fields.sort_order')} min={0} max={999} {...props} />
                    <SwitchField name="is_active" label={t('ui.taxes.fields.is_active')} badge full={false} {...props} />
                </FormSection>
                {footer}
            </section>
            <aside className="form-aside">
                <div className="card preview-card">
                    <div className="preview-eyebrow">{t('ui.taxes.preview.eyebrow')}</div>
                    <div className="preview-name">{data.name || t('ui.taxes.preview.unnamed')}</div>
                    <div className="preview-divider" />
                    <p className="form-note">{taxSummary(t, fmt, data, currency, basisLabel)}</p>
                    <div className="preview-foot">{t('ui.taxes.preview.foot')}</div>
                </div>
            </aside>
        </div>
    );
}
