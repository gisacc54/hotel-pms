import { Head, useForm } from '@inertiajs/react';
import { Field } from '../../Components/Field';
import FormFooter from '../../Components/FormFooter';
import { DateField, TextAreaField, TextField } from '../../Components/FormFields';
import FormSection from '../../Components/FormSection';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';

/** Block rooms for maintenance (FR-3.5): pick rooms by type, the nights and a reason. */
export default function RoomBlocksCreate({ roomGroups, defaults, horizon }) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({
        room_ids: [],
        first_night: defaults.first_night,
        last_night: defaults.last_night,
        reason: '',
        notes: '',
    });
    const props = { data, setData, errors };

    const toggleRoom = (id) => setData('room_ids', data.room_ids.includes(id) ? data.room_ids.filter((v) => v !== id) : [...data.room_ids, id]);
    const toggleGroup = (group) => {
        const ids = group.rooms.map((room) => room.id);
        const allOn = ids.every((id) => data.room_ids.includes(id));
        setData('room_ids', allOn ? data.room_ids.filter((id) => !ids.includes(id)) : [...new Set([...data.room_ids, ...ids])]);
    };

    const submit = (e) => {
        e.preventDefault();
        post('/admin/room-blocks');
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={t('ui.room_blocks.new')} />
            <PageHeader title={t('ui.room_blocks.new')} status={t('ui.room_blocks.create_status')} subtitle={t('ui.room_blocks.create_subtitle')} />
            <section className="card form-card">
                <FormSection num="01" title={t('ui.room_blocks.sections.rooms.title')} description={t('ui.room_blocks.sections.rooms.description')}>
                    <Field label={t('ui.room_blocks.fields.rooms')} error={errors.room_ids ?? errors['room_ids.0']} required full>
                        {() => (
                            <div className="room-picker">
                                {roomGroups.length === 0 ? <p className="form-note">{t('ui.room_blocks.no_rooms')}</p> : null}
                                {roomGroups.map((group) => (
                                    <div key={group.id} className={`room-picker-group${defaults.room_type_id === group.id ? ' is-suggested' : ''}`}>
                                        <button type="button" className="room-picker-head" onClick={() => toggleGroup(group)}>
                                            {group.name} <span className="cell-tag tag-mute">{group.code}</span>
                                            <small>{t('ui.room_blocks.select_all')}</small>
                                        </button>
                                        <div className="chip-list">
                                            {group.rooms.map((room) => {
                                                const on = data.room_ids.includes(room.id);

                                                return (
                                                    <button key={room.id} type="button" className={`chip-toggle${on ? ' is-on' : ''}`} aria-pressed={on} onClick={() => toggleRoom(room.id)}>
                                                        {room.number}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </Field>
                </FormSection>
                <FormSection num="02" title={t('ui.room_blocks.sections.nights.title')} description={t('ui.room_blocks.sections.nights.description')}>
                    <DateField name="first_night" label={t('ui.room_blocks.fields.first_night')} min={horizon.first} max={horizon.last} required {...props} />
                    <DateField name="last_night" label={t('ui.room_blocks.fields.last_night')} min={data.first_night || horizon.first} max={horizon.last} required {...props} />
                    <TextField name="reason" label={t('ui.room_blocks.fields.reason')} placeholder={t('ui.room_blocks.placeholders.reason')} maxLength={255} required full {...props} />
                    <TextAreaField name="notes" label={t('ui.room_blocks.fields.notes')} {...props} />
                </FormSection>
                <FormFooter cancelHref="/admin/room-blocks" processing={processing} submitLabel={t.choice('ui.room_blocks.save', data.room_ids.length, { count: data.room_ids.length })} />
            </section>
        </form>
    );
}

RoomBlocksCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
