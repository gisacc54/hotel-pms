import { Head, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Check, LoaderCircle, Search, UserPlus, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import Button from '../../Components/Button';
import { Field } from '../../Components/Field';
import { SelectField, SwitchField, TextAreaField, TextField } from '../../Components/FormFields';
import PageHeader from '../../Components/PageHeader';
import Stepper from '../../Components/Stepper';
import AdminLayout from '../../Layouts/AdminLayout';
import { initials } from '../../lib/format';
import { getJson } from '../../lib/http';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import RoomsEditor, { QuoteTotals, newRoom, occupancyText, quoteKey, stayOf } from './RoomsEditor';

const EMPTY_GUEST = { first_name: '', last_name: '', email: '', phone: '', nationality: '' };

/** Existing guests matching a term (name, email or phone), fetched as the receptionist types. */
function useGuestSearch(term) {
    const [results, setResults] = useState([]);

    useEffect(() => {
        const value = term.trim();

        if (value.length < 2) {
            setResults([]);

            return undefined;
        }

        let current = true;
        const handle = setTimeout(async () => {
            const response = await getJson(`/admin/guests/search?q=${encodeURIComponent(value)}`);

            if (current && response.ok) {
                setResults(response.data.guests ?? []);
            }
        }, 250);

        return () => {
            current = false;
            clearTimeout(handle);
        };
    }, [term]);

    return results;
}

function GuestList({ guests, onPick }) {
    return (
        <ul className="guest-pick">
            {guests.map((guest) => (
                <li key={guest.id}>
                    <button type="button" onClick={() => onPick(guest)}>
                        <span className="avatar">{initials(guest.name)}</span>
                        <span className="id-cell-text">
                            <span className="id-cell-name">{guest.name}</span>
                            <span className="id-cell-sub">{[guest.email, guest.phone].filter(Boolean).join(' · ') || '—'}</span>
                        </span>
                    </button>
                </li>
            ))}
        </ul>
    );
}

function GuestStep({ picked, setPicked, mode, setMode, guest, setGuest, errors, countries }) {
    const t = useT();
    const [term, setTerm] = useState('');
    const matches = useGuestSearch(mode === 'search' ? term : guest.email || (guest.phone.replace(/\D+/g, '').length >= 6 ? guest.phone : ''));
    const guestErrors = Object.fromEntries(Object.entries(errors).filter(([key]) => key.startsWith('guest.')).map(([key, value]) => [key.replace('guest.', ''), value]));
    const props = { data: guest, setData: (name, value) => setGuest({ ...guest, [name]: value }), errors: guestErrors };

    if (picked) {
        return (
            <div className="booking-step">
                <ul className="guest-pick">
                    <li>
                        <button type="button" onClick={() => setPicked(null)} aria-label={t('ui.bookings.guest.change')}>
                            <span className="avatar">{initials(picked.name)}</span>
                            <span className="id-cell-text" style={{ flex: 1 }}>
                                <span className="id-cell-name">{picked.name}</span>
                                <span className="id-cell-sub">{[picked.email, picked.phone].filter(Boolean).join(' · ') || '—'}</span>
                            </span>
                            <span className="link-btn">
                                <X size={13} strokeWidth={1.8} /> {t('ui.bookings.guest.change')}
                            </span>
                        </button>
                    </li>
                </ul>
                {errors.guest_id ? <p className="field-error-text">{errors.guest_id}</p> : null}
            </div>
        );
    }

    if (mode === 'new') {
        return (
            <div className="booking-step">
                <div className="form-grid-2">
                    <TextField name="first_name" label={t('ui.guests.fields.first_name')} maxLength={100} required autoFocus {...props} />
                    <TextField name="last_name" label={t('ui.guests.fields.last_name')} maxLength={100} required {...props} />
                    <TextField name="email" type="email" label={t('ui.guests.fields.email')} maxLength={255} {...props} />
                    <TextField name="phone" type="tel" label={t('ui.guests.fields.phone')} placeholder={t('ui.guests.placeholders.phone')} maxLength={32} {...props} />
                    <SelectField name="nationality" label={t('ui.guests.fields.nationality')} options={countries} placeholder={t('ui.guests.placeholders.country')} {...props} />
                </div>
                {matches.length > 0 ? (
                    <>
                        <p className="form-note">{t('ui.bookings.guest.already')}</p>
                        <GuestList guests={matches} onPick={setPicked} />
                    </>
                ) : null}
                <div>
                    <button type="button" className="link-btn" onClick={() => setMode('search')}>
                        <Search size={13} strokeWidth={1.8} /> {t('ui.bookings.guest.search_instead')}
                    </button>
                </div>
            </div>
        );
    }

    return (
        <div className="booking-step">
            <Field label={t('ui.bookings.guest.search_label')} hint={t('ui.bookings.guest.search_hint')}>
                {(id, aria) => <input id={id} type="search" autoFocus value={term} placeholder={t('ui.guests.search')} onChange={(e) => setTerm(e.target.value)} {...aria} />}
            </Field>
            {matches.length > 0 ? <GuestList guests={matches} onPick={setPicked} /> : null}
            {term.trim().length >= 2 && matches.length === 0 ? <p className="form-note">{t('ui.bookings.guest.no_match')}</p> : null}
            <div>
                <Button variant="ghost" onClick={() => setMode('new')}>
                    <UserPlus size={14} strokeWidth={1.8} /> {t('ui.bookings.guest.new')}
                </Button>
            </div>
            {errors.guest ? <p className="field-error-text">{errors.guest}</p> : null}
        </div>
    );
}

/**
 * New booking (FR-4.1, FR-4.13), after the template's step wizard: Guest → Stay and rooms (the
 * server prices it live, restrictions warn, availability blocks) → Review. One booking can hold
 * several rooms, each with its own type, rate plan and guests.
 */
export default function BookingsCreate({ roomTypes, ratePlans, sourceOptions, countries, range, guest: prefill, defaults }) {
    const t = useT();
    const fmt = useFormat();
    const [step, setStep] = useState(prefill ? 1 : 0);
    const [picked, setPicked] = useState(prefill);
    const [mode, setMode] = useState('search');
    const [newGuest, setNewGuest] = useState(EMPTY_GUEST);
    const [rooms, setRooms] = useState(() => [newRoom(roomTypes, ratePlans, defaults)]);
    const [quote, setQuote] = useState(null);
    const { data, setData, post, processing, errors, transform } = useForm({ source: sourceOptions[0]?.value ?? 'walk_in', arrival_time: '', notes: '', send_confirmation: true });

    const guestEmail = picked ? picked.email : newGuest.email.trim();
    const guestReady = Boolean(picked) || (mode === 'new' && newGuest.first_name.trim() !== '' && newGuest.last_name.trim() !== '');
    const stayReady = Boolean(quote?.bookable) && quote.key === quoteKey(rooms);
    const stay = stayOf(rooms);
    const warnings = (quote?.rooms ?? []).flatMap((room) => room.warnings);
    const nights = quote?.rooms?.[0]?.nights.length ?? 0;

    const steps = [
        { key: 'guest', label: t('ui.bookings.steps.guest') },
        { key: 'stay', label: t('ui.bookings.steps.stay') },
        { key: 'review', label: t('ui.bookings.steps.review') },
    ];

    const submit = () => {
        transform((form) => ({
            ...form,
            send_confirmation: Boolean(guestEmail) && form.send_confirmation,
            ...(picked ? { guest_id: picked.id } : { guest: newGuest }),
            rooms,
        }));
        post('/admin/bookings', {
            onError: (problems) => {
                const keys = Object.keys(problems);

                if (keys.some((key) => key.startsWith('guest'))) {
                    setStep(0);
                } else if (keys.some((key) => key.startsWith('rooms') || key === 'source')) {
                    setStep(1);
                }
            },
        });
    };

    const next = () => setStep((current) => Math.min(current + 1, steps.length - 1));
    const canContinue = step === 0 ? guestReady : step === 1 ? stayReady : true;
    const typeName = (id) => roomTypes.find((type) => String(type.id) === String(id))?.name ?? '';
    const planName = (id) => ratePlans.find((plan) => String(plan.id) === String(id))?.name ?? '';

    return (
        <>
            <Head title={t('ui.bookings.new')} />
            <PageHeader
                title={t('ui.bookings.new')}
                status={t('ui.bookings.create_status')}
                primaryAction={
                    <Button variant="ghost" href="/admin/bookings">
                        <X size={15} strokeWidth={1.8} /> {t('ui.actions.cancel')}
                    </Button>
                }
            />

            <div className="booking-grid">
                <div>
                    <section className="card">
                        <div className="card-pad">
                            <Stepper steps={steps} current={step} onStep={setStep} />

                            {step === 0 ? (
                                <GuestStep picked={picked} setPicked={setPicked} mode={mode} setMode={setMode} guest={newGuest} setGuest={setNewGuest} errors={errors} countries={countries} />
                            ) : null}

                            {step === 1 ? (
                                <div className="booking-step">
                                    <SelectField name="source" label={t('ui.bookings.fields.source')} options={sourceOptions} required data={data} setData={setData} errors={errors} />
                                    <RoomsEditor
                                        rooms={rooms}
                                        setRooms={setRooms}
                                        roomTypes={roomTypes}
                                        ratePlans={ratePlans}
                                        range={range}
                                        errors={errors}
                                        onQuote={setQuote}
                                    />
                                </div>
                            ) : null}

                            {step === 2 ? (
                                <div className="booking-step">
                                    {warnings.length > 0 ? (
                                        <ul className="notice-list">
                                            {warnings.map((warning, index) => (
                                                <li key={index}>{warning.message}</li>
                                            ))}
                                            <li>{t('ui.bookings.warnings_note')}</li>
                                        </ul>
                                    ) : null}
                                    <div className="form-grid-2">
                                        <Field label={t('ui.bookings.fields.arrival_time')} error={errors.arrival_time} hint={t('ui.bookings.hints.arrival_time')}>
                                            {(id, aria) => <input id={id} type="time" value={data.arrival_time} onChange={(e) => setData('arrival_time', e.target.value)} {...aria} />}
                                        </Field>
                                    </div>
                                    <TextAreaField name="notes" label={t('ui.bookings.fields.notes')} hint={t('ui.bookings.hints.notes')} data={data} setData={setData} errors={errors} />
                                    <SwitchField
                                        name="send_confirmation"
                                        label={t('ui.bookings.fields.send_confirmation')}
                                        hint={guestEmail ? t('ui.bookings.hints.send_confirmation', { email: guestEmail }) : t('ui.bookings.hints.no_email')}
                                        data={{ send_confirmation: Boolean(guestEmail) && data.send_confirmation }}
                                        setData={(name, value) => guestEmail && setData(name, value)}
                                        errors={errors}
                                    />
                                    {errors.rooms ? <p className="field-error-text">{errors.rooms}</p> : null}
                                </div>
                            ) : null}
                        </div>
                        <div className="form-foot">
                            <span className="hint">{step === 1 && quote && !quote.bookable ? t('ui.bookings.not_bookable') : t('ui.form.required_note')}</span>
                            <div className="form-foot-actions">
                                {step > 0 ? (
                                    <Button variant="ghost" onClick={() => setStep(step - 1)}>
                                        <ArrowLeft size={15} strokeWidth={1.8} /> {t('ui.bookings.back')}
                                    </Button>
                                ) : null}
                                {step < steps.length - 1 ? (
                                    <Button onClick={next} disabled={!canContinue}>
                                        {t('ui.bookings.continue')} <ArrowRight size={15} strokeWidth={1.8} />
                                    </Button>
                                ) : (
                                    <Button onClick={submit} disabled={processing || !guestReady || !stayReady} className={processing ? 'is-loading' : ''}>
                                        {processing ? <LoaderCircle size={15} className="spin" /> : <Check size={15} strokeWidth={1.8} />} {t('ui.bookings.save')}
                                    </Button>
                                )}
                            </div>
                        </div>
                    </section>
                </div>

                <aside className="booking-aside">
                    <section className="card">
                        <header className="card-head">
                            <div className="card-head-l">
                                <h2>{t('ui.bookings.summary')}</h2>
                            </div>
                        </header>
                        <dl className="kv-list">
                            <div>
                                <dt>{t('ui.bookings.fields.guest')}</dt>
                                <dd>{picked?.name ?? ([newGuest.first_name, newGuest.last_name].filter(Boolean).join(' ') || '—')}</dd>
                            </div>
                            <div>
                                <dt>{t('ui.bookings.fields.dates')}</dt>
                                <dd>
                                    {fmt.stayDate(stay.arrival, { day: 'numeric', month: 'short' })} – {fmt.stayDate(stay.departure, { day: 'numeric', month: 'short', year: 'numeric' })}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('ui.bookings.fields.nights')}</dt>
                                <dd>{nights > 0 ? fmt.number(nights) : '—'}</dd>
                            </div>
                            {rooms.map((room, index) => (
                                <div key={index}>
                                    <dt>{t('ui.bookings.room_number', { number: index + 1 })}</dt>
                                    <dd>
                                        {typeName(room.room_type_id)}
                                        <div className="id-cell-sub">
                                            {planName(room.rate_plan_id)} · {occupancyText(t, room.adults, room.children)}
                                        </div>
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        {quote ? (
                            <div className="card-pad" style={{ borderTop: '1px solid var(--line)' }}>
                                <QuoteTotals totals={quote} currency={quote.currency} />
                            </div>
                        ) : null}
                    </section>
                </aside>
            </div>
        </>
    );
}

BookingsCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
