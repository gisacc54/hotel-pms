import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import FormFooter from '../../Components/FormFooter';
import { NumberField, SelectField, SwitchField, TextField } from '../../Components/FormFields';
import FormSection from '../../Components/FormSection';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import RoomForm from './Form';

function RangeForm({ roomTypeOptions, maxRange }) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({
        room_type_id: roomTypeOptions.length === 1 ? roomTypeOptions[0].value : '',
        prefix: '',
        first_number: '',
        last_number: '',
        floor: '',
        is_active: true,
    });
    const props = { data, setData, errors };
    const first = Number.parseInt(data.first_number, 10);
    const last = Number.parseInt(data.last_number, 10);
    const count = Number.isInteger(first) && Number.isInteger(last) && last >= first ? last - first + 1 : 0;

    const submit = (e) => {
        e.preventDefault();
        post('/admin/rooms/range');
    };

    return (
        <form onSubmit={submit} noValidate className="card form-card">
            <FormSection num="01" title={t('ui.rooms.sections.range.title')} description={t('ui.rooms.sections.range.description', { max: maxRange })}>
                <SelectField name="room_type_id" label={t('ui.rooms.fields.room_type')} options={roomTypeOptions} placeholder={t('ui.rooms.placeholders.room_type')} required {...props} />
                <TextField name="prefix" label={t('ui.rooms.fields.prefix')} hint={t('ui.rooms.hints.prefix')} maxLength={10} {...props} />
                <NumberField name="first_number" label={t('ui.rooms.fields.first_number')} min={0} max={99999} required {...props} />
                <NumberField name="last_number" label={t('ui.rooms.fields.last_number')} min={0} max={99999} required {...props} />
                <TextField name="floor" label={t('ui.rooms.fields.floor')} placeholder={t('ui.rooms.placeholders.floor')} maxLength={20} {...props} />
                <SwitchField name="is_active" label={t('ui.rooms.fields.is_active')} hint={t('ui.rooms.hints.is_active')} badge full={false} {...props} />
                <p className="field-full form-note">
                    {count > 0
                        ? t.choice('ui.rooms.range_preview', count, { count, first: `${data.prefix}${first}`, last: `${data.prefix}${last}` })
                        : t('ui.rooms.range_hint')}
                </p>
            </FormSection>
            <FormFooter cancelHref="/admin/rooms" processing={processing} submitLabel={t('ui.rooms.save_range')} />
        </form>
    );
}

function SingleForm({ roomTypeOptions }) {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({
        number: '',
        room_type_id: roomTypeOptions.length === 1 ? roomTypeOptions[0].value : '',
        floor: '',
        notes: '',
        sort_order: '0',
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/rooms');
    };

    return (
        <form onSubmit={submit} noValidate>
            <RoomForm
                data={data}
                setData={setData}
                errors={errors}
                roomTypeOptions={roomTypeOptions}
                footer={<FormFooter cancelHref="/admin/rooms" processing={processing} submitLabel={t('ui.rooms.save')} />}
            />
        </form>
    );
}

export default function RoomsCreate({ roomTypeOptions, maxRange }) {
    const t = useT();
    const [mode, setMode] = useState('range');

    return (
        <>
            <Head title={t('ui.rooms.new')} />
            <PageHeader title={t('ui.rooms.new')} status={t('ui.rooms.create_status')} subtitle={roomTypeOptions.length === 0 ? t('ui.rooms.no_room_types') : undefined} />
            <div className="chip-list" role="tablist" style={{ marginBottom: 14 }}>
                {['range', 'single'].map((option) => (
                    <button key={option} type="button" role="tab" aria-selected={mode === option} className={`chip-toggle${mode === option ? ' is-on' : ''}`} onClick={() => setMode(option)}>
                        {t(`ui.rooms.modes.${option}`)}
                    </button>
                ))}
            </div>
            {mode === 'range' ? <RangeForm roomTypeOptions={roomTypeOptions} maxRange={maxRange} /> : <SingleForm roomTypeOptions={roomTypeOptions} />}
        </>
    );
}

RoomsCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
