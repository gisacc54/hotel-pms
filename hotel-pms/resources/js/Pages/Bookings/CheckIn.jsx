import { Head, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, IdCard, LoaderCircle, LogIn, Wallet, X } from 'lucide-react';
import { useState } from 'react';
import Button from '../../Components/Button';
import { Field, Switch } from '../../Components/Field';
import { DateField, MoneyField, SelectField, SwitchField, TextField } from '../../Components/FormFields';
import PageHeader from '../../Components/PageHeader';
import Stepper from '../../Components/Stepper';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import RoomPicker, { isReady } from './RoomPicker';

const pick = (errors, prefix) => Object.fromEntries(Object.entries(errors).filter(([key]) => key.startsWith(`${prefix}.`)).map(([key, value]) => [key.slice(prefix.length + 1), value]));

/**
 * Check-in (FR-5.2, FR-5.3), after the template's step wizard: Guest and ID (details confirmed,
 * passport or ID recorded and checked against the original) → Rooms (a free room for each booked
 * room, clean first; a room that is not clean needs a manager) → Confirm, with an optional
 * deposit taken on the main bill (FR-5.2).
 */
export default function BookingsCheckIn({ booking, guest, documents, rooms, can, countries, documentTypes, payment }) {
    const t = useT();
    const fmt = useFormat();
    const [step, setStep] = useState(0);
    const [documentChoice, setDocumentChoice] = useState(documents[0] ? String(documents[0].id) : 'new');
    const [idChecked, setIdChecked] = useState(false);
    const { data, setData, post, processing, errors, transform } = useForm({
        guest: { ...guest, email: guest.email ?? '', phone: guest.phone ?? '', nationality: guest.nationality ?? '', country_code: guest.country_code ?? '', city: guest.city ?? '', address: guest.address ?? '', date_of_birth: guest.date_of_birth ?? '' },
        document: { type: 'passport', number: '', issuing_country: guest.nationality ?? '', expiry_date: '', verified: false },
        rooms: Object.fromEntries(rooms.map((room) => [room.id, String(room.current?.id ?? room.suggested_room_id ?? '')])),
        override: false,
        deposit: { payment_method_id: payment.methods[0] ? String(payment.methods[0].id) : '', currency: payment.currency, amount: '', reference: '', is_vcc: false },
    });
    const setDeposit = (name, value) => setData('deposit', { ...data.deposit, [name]: value });
    const takesDeposit = can.deposit && data.deposit.amount.trim() !== '';

    const setGuest = (name, value) => setData('guest', { ...data.guest, [name]: value });
    const setDocument = (name, value) => setData('document', { ...data.document, [name]: value });
    const chosen = rooms.map((room) => ({ room, option: room.options.find((option) => String(option.id) === String(data.rooms[room.id])) }));
    const notReady = chosen.filter(({ option }) => option && !isReady(option.status));
    const guestReady = data.guest.first_name.trim() !== '' && data.guest.last_name.trim() !== '' && idChecked && (documentChoice !== 'new' || data.document.number.trim() !== '');
    const roomsReady = chosen.every(({ option }) => option) && (notReady.length === 0 || data.override);

    const steps = [
        { key: 'guest', label: t('ui.stays.steps.guest') },
        { key: 'rooms', label: t('ui.stays.steps.rooms') },
        { key: 'confirm', label: t('ui.stays.steps.confirm') },
    ];

    const submit = () => {
        transform((form) => ({
            guest: form.guest,
            ...(documentChoice === 'new' ? { document: { ...form.document, verified: idChecked } } : { verify_document_id: documentChoice }),
            rooms: form.rooms,
            override: notReady.length > 0 && form.override,
            ...(takesDeposit ? { deposit: form.deposit } : {}),
        }));
        post(`/admin/bookings/${booking.id}/check-in`, {
            onError: (problems) => {
                const keys = Object.keys(problems);
                setStep(keys.some((key) => key.startsWith('guest') || key.startsWith('document') || key === 'verify_document_id') ? 0 : keys.some((key) => key.startsWith('deposit')) ? 2 : 1);
            },
        });
    };

    const selectedDocument = documents.find((doc) => String(doc.id) === documentChoice);
    const canContinue = step === 0 ? guestReady : step === 1 ? roomsReady : true;

    return (
        <>
            <Head title={t('ui.stays.check_in_title', { number: booking.number })} />
            <PageHeader
                title={t('ui.stays.check_in_title', { number: booking.number })}
                status={t('ui.stays.check_in_status')}
                subtitle={`${fmt.stayDate(booking.arrival)} – ${fmt.stayDate(booking.departure)} · ${t.choice('ui.bookings.nights', booking.nights, { count: fmt.number(booking.nights) })}`}
                primaryAction={
                    <Button variant="ghost" href={`/admin/bookings/${booking.id}`}>
                        <X size={15} strokeWidth={1.8} /> {t('ui.actions.cancel')}
                    </Button>
                }
            />

            <section className="card">
                <div className="card-pad">
                    <Stepper steps={steps} current={step} onStep={setStep} />

                    {step === 0 ? (
                        <div className="booking-step">
                            <div className="form-grid-2">
                                <TextField name="first_name" label={t('ui.guests.fields.first_name')} maxLength={100} required data={data.guest} setData={setGuest} errors={pick(errors, 'guest')} />
                                <TextField name="last_name" label={t('ui.guests.fields.last_name')} maxLength={100} required data={data.guest} setData={setGuest} errors={pick(errors, 'guest')} />
                                <TextField name="email" type="email" label={t('ui.guests.fields.email')} maxLength={255} data={data.guest} setData={setGuest} errors={pick(errors, 'guest')} />
                                <TextField name="phone" type="tel" label={t('ui.guests.fields.phone')} maxLength={32} data={data.guest} setData={setGuest} errors={pick(errors, 'guest')} />
                                <SelectField name="nationality" label={t('ui.guests.fields.nationality')} options={countries} placeholder={t('ui.guests.placeholders.country')} data={data.guest} setData={setGuest} errors={pick(errors, 'guest')} />
                                <DateField name="date_of_birth" label={t('ui.guests.fields.date_of_birth')} data={data.guest} setData={setGuest} errors={pick(errors, 'guest')} />
                                <SelectField name="country_code" label={t('ui.guests.fields.country')} options={countries} placeholder={t('ui.guests.placeholders.country')} data={data.guest} setData={setGuest} errors={pick(errors, 'guest')} />
                                <TextField name="city" label={t('ui.guests.fields.city')} maxLength={100} data={data.guest} setData={setGuest} errors={pick(errors, 'guest')} />
                                <TextField name="address" label={t('ui.guests.fields.address')} maxLength={255} full data={data.guest} setData={setGuest} errors={pick(errors, 'guest')} />
                            </div>

                            <fieldset className="bulk-line">
                                <legend>
                                    <IdCard size={14} strokeWidth={1.8} /> {t('ui.stays.id_document')}
                                </legend>
                                <div className="chip-list" role="radiogroup" aria-label={t('ui.stays.id_document')}>
                                    {documents.map((doc) => (
                                        <button key={doc.id} type="button" role="radio" aria-checked={documentChoice === String(doc.id)} className={`chip-toggle${documentChoice === String(doc.id) ? ' is-on' : ''}`} onClick={() => setDocumentChoice(String(doc.id))}>
                                            {doc.type_label} {doc.masked}
                                            {doc.expired ? ` · ${t('ui.guests.documents.expired')}` : ''}
                                        </button>
                                    ))}
                                    <button type="button" role="radio" aria-checked={documentChoice === 'new'} className={`chip-toggle${documentChoice === 'new' ? ' is-on' : ''}`} onClick={() => setDocumentChoice('new')}>
                                        {t('ui.stays.new_document')}
                                    </button>
                                </div>
                                {documentChoice === 'new' ? (
                                    <div className="form-grid-2">
                                        <SelectField name="type" label={t('ui.guests.fields.document_type')} options={documentTypes} required data={data.document} setData={setDocument} errors={pick(errors, 'document')} />
                                        <TextField name="number" label={t('ui.guests.fields.document_number')} maxLength={50} autoComplete="off" required data={data.document} setData={setDocument} errors={pick(errors, 'document')} />
                                        <SelectField name="issuing_country" label={t('ui.guests.fields.issuing_country')} options={countries} placeholder={t('ui.guests.placeholders.country')} data={data.document} setData={setDocument} errors={pick(errors, 'document')} />
                                        <DateField name="expiry_date" label={t('ui.guests.fields.expiry_date')} data={data.document} setData={setDocument} errors={pick(errors, 'document')} />
                                    </div>
                                ) : null}
                                <Field label={t('ui.stays.id_checked')} error={errors.document ?? errors.verify_document_id} hint={t('ui.stays.id_checked_hint')}>
                                    {(id) => (
                                        <div className="switch-row">
                                            <Switch id={id} checked={idChecked} onChange={setIdChecked} />
                                        </div>
                                    )}
                                </Field>
                            </fieldset>
                        </div>
                    ) : null}

                    {step === 1 ? (
                        <div className="booking-step">
                            {rooms.map((room) => (
                                <fieldset key={room.id} className="bulk-line">
                                    <legend>
                                        {t('ui.bookings.room_number', { number: room.position })} · {room.room_type.name}
                                    </legend>
                                    <RoomPicker choice={room} value={data.rooms[room.id]} onChange={(value) => setData('rooms', { ...data.rooms, [room.id]: value })} error={errors[`rooms.${room.id}`]} />
                                </fieldset>
                            ))}
                            {notReady.length > 0 ? (
                                <ul className="notice-list">
                                    <li>{t('ui.stays.not_ready', { rooms: notReady.map(({ option }) => option.number).join(', ') })}</li>
                                </ul>
                            ) : null}
                            {notReady.length > 0 && can.override ? (
                                <SwitchField name="override" label={t('ui.stays.override')} hint={t('ui.stays.override_hint')} data={data} setData={setData} errors={errors} />
                            ) : null}
                        </div>
                    ) : null}

                    {step === 2 ? (
                        <div className="booking-step">
                            <dl className="kv-list">
                                <div>
                                    <dt>{t('ui.bookings.fields.guest')}</dt>
                                    <dd>
                                        {data.guest.first_name} {data.guest.last_name}
                                    </dd>
                                </div>
                                <div>
                                    <dt>{t('ui.stays.id_document')}</dt>
                                    <dd>{selectedDocument ? `${selectedDocument.type_label} ${selectedDocument.masked}` : `${documentTypes.find((type) => type.value === data.document.type)?.label ?? ''} •••• ${data.document.number.replace(/[^A-Za-z0-9]/g, '').slice(-4)}`}</dd>
                                </div>
                                {chosen.map(({ room, option }) => (
                                    <div key={room.id}>
                                        <dt>{t('ui.bookings.room_number', { number: room.position })}</dt>
                                        <dd>
                                            {option ? t('ui.bookings.room_label', { number: option.number }) : '—'} · {room.room_type.code}
                                        </dd>
                                    </div>
                                ))}
                                <div>
                                    <dt>{t('ui.bookings.fields.departure')}</dt>
                                    <dd>{fmt.stayDate(booking.departure)}</dd>
                                </div>
                            </dl>
                            {can.deposit ? (
                                <fieldset className="bulk-line">
                                    <legend>
                                        <Wallet size={14} strokeWidth={1.8} /> {t('ui.stays.deposit.title')}
                                    </legend>
                                    <p className="form-note" style={{ margin: 0 }}>
                                        {t('ui.stays.deposit.hint', { amount: fmt.money(payment.balance, payment.currency) })}
                                    </p>
                                    <div className="form-grid-2">
                                        <SelectField
                                            name="payment_method_id"
                                            label={t('ui.billing.payment.method')}
                                            options={payment.methods.map((method) => ({ value: String(method.id), label: method.name }))}
                                            data={data.deposit}
                                            setData={setDeposit}
                                            errors={pick(errors, 'deposit')}
                                        />
                                        {payment.second_currency ? (
                                            <SelectField
                                                name="currency"
                                                label={t('ui.billing.payment.currency')}
                                                options={[payment.currency, payment.second_currency].map((code) => ({ value: code, label: code }))}
                                                data={data.deposit}
                                                setData={setDeposit}
                                                errors={pick(errors, 'deposit')}
                                            />
                                        ) : null}
                                        <MoneyField name="amount" label={t('ui.stays.deposit.amount')} currency={data.deposit.currency} hint={t('ui.stays.deposit.optional')} data={data.deposit} setData={setDeposit} errors={pick(errors, 'deposit')} />
                                        <TextField name="reference" label={t('ui.billing.payment.reference')} maxLength={100} data={data.deposit} setData={setDeposit} errors={pick(errors, 'deposit')} />
                                    </div>
                                    {payment.vcc ? <SwitchField name="is_vcc" label={t('ui.billing.payment.vcc')} data={data.deposit} setData={setDeposit} errors={pick(errors, 'deposit')} /> : null}
                                </fieldset>
                            ) : null}
                        </div>
                    ) : null}
                </div>
                <div className="form-foot">
                    <span className="hint">{step === 0 && !idChecked ? t('ui.stays.id_checked_hint') : t('ui.form.required_note')}</span>
                    <div className="form-foot-actions">
                        {step > 0 ? (
                            <Button variant="ghost" onClick={() => setStep(step - 1)}>
                                <ArrowLeft size={15} strokeWidth={1.8} /> {t('ui.bookings.back')}
                            </Button>
                        ) : null}
                        {step < steps.length - 1 ? (
                            <Button onClick={() => setStep(step + 1)} disabled={!canContinue}>
                                {t('ui.bookings.continue')} <ArrowRight size={15} strokeWidth={1.8} />
                            </Button>
                        ) : (
                            <Button onClick={submit} disabled={processing || !guestReady || !roomsReady} className={processing ? 'is-loading' : ''}>
                                {processing ? <LoaderCircle size={15} className="spin" /> : <LogIn size={15} strokeWidth={1.8} />} {t('ui.stays.check_in')}
                            </Button>
                        )}
                    </div>
                </div>
            </section>
        </>
    );
}

BookingsCheckIn.layout = (page) => <AdminLayout>{page}</AdminLayout>;
