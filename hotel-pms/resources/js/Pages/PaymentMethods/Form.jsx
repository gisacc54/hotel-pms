import FormSection from '../../Components/FormSection';
import { NumberField, SelectField, SwitchField, TextField } from '../../Components/FormFields';
import { useT } from '../../lib/i18n';

/** Payment method fields (FR-2.12), shared by Create and Edit. */
export default function PaymentMethodForm({ data, setData, errors, typeOptions, footer = null }) {
    const t = useT();
    const props = { data, setData, errors };

    return (
        <section className="card form-card">
            <FormSection num="01" title={t('ui.payment_methods.sections.details.title')} description={t('ui.payment_methods.sections.details.description')}>
                <TextField name="name" label={t('ui.payment_methods.fields.name')} placeholder={t('ui.payment_methods.placeholders.name')} maxLength={100} required autoFocus {...props} />
                <SelectField name="type" label={t('ui.payment_methods.fields.type')} options={typeOptions} hint={t('ui.payment_methods.hints.type')} required {...props} />
                <NumberField name="sort_order" label={t('ui.payment_methods.fields.sort_order')} min={0} max={999} {...props} />
                <SwitchField name="is_active" label={t('ui.payment_methods.fields.is_active')} badge full={false} {...props} />
            </FormSection>
            {footer}
        </section>
    );
}
