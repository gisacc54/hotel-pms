import FormSection from '../../Components/FormSection';
import { MoneyField, NumberField, RadioListField, SwitchField, TextAreaField, TextField } from '../../Components/FormFields';
import { useT } from '../../lib/i18n';

/** Extra fields (FR-2.11), shared by Create and Edit. */
export default function ExtraForm({ data, setData, errors, pricingModeOptions, currency, footer = null }) {
    const t = useT();
    const props = { data, setData, errors };

    return (
        <section className="card form-card">
            <FormSection num="01" title={t('ui.extras.sections.details.title')} description={t('ui.extras.sections.details.description')}>
                <TextField name="name" label={t('ui.extras.fields.name')} placeholder={t('ui.extras.placeholders.name')} maxLength={100} required autoFocus {...props} />
                <MoneyField name="price" label={t('ui.extras.fields.price')} currency={currency} required {...props} />
                <RadioListField name="pricing_mode" label={t('ui.extras.fields.pricing_mode')} options={pricingModeOptions} {...props} />
                <TextAreaField name="description" label={t('ui.extras.fields.description')} {...props} />
            </FormSection>
            <FormSection num="02" title={t('ui.extras.sections.display.title')} description={t('ui.extras.sections.display.description')}>
                <NumberField name="sort_order" label={t('ui.extras.fields.sort_order')} min={0} max={999} {...props} />
                <SwitchField name="is_active" label={t('ui.extras.fields.is_active')} badge full={false} {...props} />
            </FormSection>
            {footer}
        </section>
    );
}
