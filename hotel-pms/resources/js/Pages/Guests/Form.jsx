import FormSection from '../../Components/FormSection';
import { DateField, SelectField, SwitchField, TextField } from '../../Components/FormFields';
import { useT } from '../../lib/i18n';

/** Guest profile fields (FR-6.1) and, on create, an optional first ID document (FR-6.2). */
export default function GuestForm({ data, setData, errors, countries, documentTypes, withDocument = false, footer = null }) {
    const t = useT();
    const props = { data, setData, errors };
    const doc = data.document ?? {};
    const setDoc = (name, value) => setData('document', { ...doc, [name]: value });
    const docProps = { data: doc, setData: setDoc, errors: Object.fromEntries(Object.entries(errors).filter(([key]) => key.startsWith('document.')).map(([key, value]) => [key.replace('document.', ''), value])) };

    return (
        <section className="card form-card">
            <FormSection num="01" title={t('ui.guests.sections.name.title')} description={t('ui.guests.sections.name.description')}>
                <TextField name="first_name" label={t('ui.guests.fields.first_name')} maxLength={100} required autoFocus {...props} />
                <TextField name="last_name" label={t('ui.guests.fields.last_name')} maxLength={100} required {...props} />
            </FormSection>
            <FormSection num="02" title={t('ui.guests.sections.contact.title')} description={t('ui.guests.sections.contact.description')}>
                <TextField name="email" type="email" label={t('ui.guests.fields.email')} maxLength={255} {...props} />
                <TextField name="phone" type="tel" label={t('ui.guests.fields.phone')} placeholder={t('ui.guests.placeholders.phone')} maxLength={32} {...props} />
            </FormSection>
            <FormSection num="03" title={t('ui.guests.sections.personal.title')} description={t('ui.guests.sections.personal.description')}>
                <SelectField name="nationality" label={t('ui.guests.fields.nationality')} options={countries} placeholder={t('ui.guests.placeholders.country')} {...props} />
                <DateField name="date_of_birth" label={t('ui.guests.fields.date_of_birth')} {...props} />
                <SelectField name="country_code" label={t('ui.guests.fields.country')} options={countries} placeholder={t('ui.guests.placeholders.country')} {...props} />
                <TextField name="city" label={t('ui.guests.fields.city')} maxLength={100} {...props} />
                <TextField name="address" label={t('ui.guests.fields.address')} maxLength={255} full {...props} />
            </FormSection>
            {withDocument ? (
                <FormSection num="04" title={t('ui.guests.sections.document.title')} description={t('ui.guests.sections.document.description')}>
                    <SelectField name="type" label={t('ui.guests.fields.document_type')} options={documentTypes} {...docProps} />
                    <TextField name="number" label={t('ui.guests.fields.document_number')} maxLength={50} autoComplete="off" {...docProps} />
                    <SelectField name="issuing_country" label={t('ui.guests.fields.issuing_country')} options={countries} placeholder={t('ui.guests.placeholders.country')} {...docProps} />
                    <DateField name="expiry_date" label={t('ui.guests.fields.expiry_date')} {...docProps} />
                    <SwitchField name="verified" label={t('ui.guests.fields.verified')} hint={t('ui.guests.hints.verified')} {...docProps} />
                </FormSection>
            ) : null}
            {footer}
        </section>
    );
}
