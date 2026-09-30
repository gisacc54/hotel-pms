import { NumberField, SelectField, SwitchField, TextAreaField, TextField } from '../../Components/FormFields';
import FormSection from '../../Components/FormSection';
import { useT } from '../../lib/i18n';

/** One room's fields (FR-2.3), shared by Create ("one room") and Edit. */
export default function RoomForm({ data, setData, errors, roomTypeOptions, footer = null }) {
    const t = useT();
    const props = { data, setData, errors };

    return (
        <section className="card form-card">
            <FormSection num="01" title={t('ui.rooms.sections.details.title')} description={t('ui.rooms.sections.details.description')}>
                <TextField name="number" label={t('ui.rooms.fields.number')} placeholder={t('ui.rooms.placeholders.number')} maxLength={20} required autoFocus {...props} />
                <SelectField name="room_type_id" label={t('ui.rooms.fields.room_type')} options={roomTypeOptions} placeholder={t('ui.rooms.placeholders.room_type')} required {...props} />
                <TextField name="floor" label={t('ui.rooms.fields.floor')} placeholder={t('ui.rooms.placeholders.floor')} maxLength={20} {...props} />
                <NumberField name="sort_order" label={t('ui.rooms.fields.sort_order')} hint={t('ui.rooms.hints.sort_order')} min={0} max={9999} {...props} />
                <TextAreaField name="notes" label={t('ui.rooms.fields.notes')} {...props} />
            </FormSection>
            <FormSection num="02" title={t('ui.rooms.sections.sale.title')} description={t('ui.rooms.sections.sale.description')}>
                <SwitchField name="is_active" label={t('ui.rooms.fields.is_active')} hint={t('ui.rooms.hints.is_active')} badge {...props} />
            </FormSection>
            {footer}
        </section>
    );
}
