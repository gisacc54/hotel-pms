import { Plus, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Button from '../../Components/Button';
import { Field } from '../../Components/Field';
import { postJson } from '../../lib/http';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

export const newRoom = (roomTypes, ratePlans, dates) => {
    const type = roomTypes[0];
    const plan = ratePlans.find((candidate) => candidate.room_type_id === type?.id);

    return {
        room_type_id: type ? String(type.id) : '',
        rate_plan_id: plan ? String(plan.id) : '',
        arrival: dates?.arrival ?? '',
        departure: dates?.departure ?? '',
        adults: '2',
        children: '0',
    };
};

/** The whole stay of several rooms: first arrival and last departure. */
export const stayOf = (rooms) => ({
    arrival: rooms.map((room) => room.arrival).filter(Boolean).sort()[0] ?? '',
    departure: rooms.map((room) => room.departure).filter(Boolean).sort().at(-1) ?? '',
});

/** "Standard · Bed & breakfast", or just the name when it already says the meal plan. */
export const planLabel = (plan) => (plan ? [...new Set([plan.name, plan.meal_plan])].join(' · ') : '—');

export const isZero = (amount) => /^-?0+(\.0+)?$/.test(String(amount ?? '0'));

/** "2 adults · 1 child" for a room's guests (numbers may arrive as form strings). */
export function occupancyText(t, adults, children) {
    const grown = Number(adults) || 0;
    const young = Number(children) || 0;

    return [t.choice('ui.bookings.adults', grown, { count: grown }), young > 0 ? t.choice('ui.bookings.children', young, { count: young }) : null].filter(Boolean).join(' · ');
}

/** What a quote was priced for; a quote whose key differs from the form's is out of date. */
export const quoteKey = (rooms) => JSON.stringify(rooms);

/** The priced totals of a quote or a saved booking: rooms, included taxes, added taxes, total. */
export function QuoteTotals({ totals, currency }) {
    const t = useT();
    const fmt = useFormat();

    return (
        <div className="quote-total">
            <div>
                <span>{t('ui.bookings.totals.rooms')}</span>
                <b>{fmt.money(totals.amount, currency)}</b>
            </div>
            {!isZero(totals.included_taxes) ? (
                <div className="dim">
                    <span>{t('ui.bookings.totals.included_taxes')}</span>
                    <span>{fmt.money(totals.included_taxes, currency)}</span>
                </div>
            ) : null}
            {!isZero(totals.added_taxes) ? (
                <div>
                    <span>{t('ui.bookings.totals.added_taxes')}</span>
                    <span>{fmt.money(totals.added_taxes, currency)}</span>
                </div>
            ) : null}
            <div className="is-total">
                <span>{t('ui.bookings.totals.total')}</span>
                <span>{fmt.money(totals.total, currency)}</span>
            </div>
        </div>
    );
}

function DateFields({ room, onChange, range, error, prefix }) {
    const t = useT();

    return (
        <div className="form-grid-2">
            <Field label={t('ui.bookings.fields.arrival')} error={error(`${prefix}.arrival`)} required>
                {(id, aria) => <input id={id} type="date" min={range.today} max={range.last_departure} value={room.arrival} onChange={(e) => onChange({ arrival: e.target.value })} {...aria} />}
            </Field>
            <Field label={t('ui.bookings.fields.departure')} error={error(`${prefix}.departure`)} required>
                {(id, aria) => (
                    <input id={id} type="date" min={room.arrival || range.today} max={range.last_departure} value={room.departure} onChange={(e) => onChange({ departure: e.target.value })} {...aria} />
                )}
            </Field>
        </div>
    );
}

/**
 * The booking's rooms (FR-4.1, FR-4.13) with the server's live price: nightly prices, taxes,
 * restriction warnings (staff may still book) and availability errors (cannot book). Prices are
 * never calculated in the browser. Rooms that share their dates get one pair of date fields; a
 * booking whose rooms have different dates gets them per room. `onQuote` receives the latest
 * quote with the `key` it was priced for (see quoteKey), or null while the input is invalid.
 */
export default function RoomsEditor({ rooms, setRooms, roomTypes, ratePlans, range, errors = {}, bookingId = null, onQuote }) {
    const t = useT();
    const fmt = useFormat();
    const [quote, setQuote] = useState(null);
    const [quoteErrors, setQuoteErrors] = useState({});
    const [loading, setLoading] = useState(false);
    const latest = useRef(0);

    const key = quoteKey(rooms);
    const shared = rooms.every((room) => room.arrival === rooms[0].arrival && room.departure === rooms[0].departure);

    useEffect(() => {
        const ticket = ++latest.current;
        setLoading(true);

        const handle = setTimeout(async () => {
            const response = await postJson('/admin/bookings/quote', { rooms, booking_id: bookingId });

            if (ticket !== latest.current) {
                return;
            }

            setLoading(false);
            setQuote(response.ok ? response.data : null);
            setQuoteErrors(response.ok ? {} : (response.data.errors ?? {}));
            onQuote?.(response.ok ? { ...response.data, key } : null);
        }, 350);

        return () => clearTimeout(handle);
    }, [key]);

    const setRoom = (index, changes) => setRooms(rooms.map((room, i) => (i === index ? { ...room, ...changes } : room)));
    const typeOf = (room) => roomTypes.find((type) => String(type.id) === String(room.room_type_id));
    const error = (name) => errors[name] ?? quoteErrors[name]?.[0];

    return (
        <div className="booking-step">
            {shared ? <DateFields room={rooms[0]} onChange={(changes) => setRooms(rooms.map((room) => ({ ...room, ...changes })))} range={range} error={error} prefix="rooms.0" /> : null}

            {rooms.map((room, index) => {
                const type = typeOf(room);
                const plans = ratePlans.filter((plan) => String(plan.room_type_id) === String(room.room_type_id));
                const priced = quote?.rooms?.[index];

                return (
                    <fieldset key={index} className="bulk-line">
                        <legend>
                            {t('ui.bookings.room_number', { number: index + 1 })}
                            {rooms.length > 1 ? (
                                <button type="button" className="link-btn" onClick={() => setRooms(rooms.filter((_, i) => i !== index))}>
                                    <Trash2 size={13} strokeWidth={1.8} /> {t('ui.bookings.remove_room')}
                                </button>
                            ) : null}
                        </legend>
                        {shared ? null : <DateFields room={room} onChange={(changes) => setRoom(index, changes)} range={range} error={error} prefix={`rooms.${index}`} />}
                        <div className="form-grid-2">
                            <Field label={t('ui.bookings.fields.room_type')} error={error(`rooms.${index}.room_type_id`)} required>
                                {(id, aria) => (
                                    <select
                                        id={id}
                                        value={room.room_type_id}
                                        onChange={(e) => {
                                            const plan = ratePlans.find((candidate) => String(candidate.room_type_id) === e.target.value);
                                            setRoom(index, { room_type_id: e.target.value, rate_plan_id: plan ? String(plan.id) : '' });
                                        }}
                                        {...aria}
                                    >
                                        {roomTypes.map((option) => (
                                            <option key={option.id} value={option.id}>
                                                {option.name} ({option.code})
                                            </option>
                                        ))}
                                    </select>
                                )}
                            </Field>
                            <Field label={t('ui.bookings.fields.rate_plan')} error={error(`rooms.${index}.rate_plan_id`)} required>
                                {(id, aria) => (
                                    <select id={id} value={room.rate_plan_id} onChange={(e) => setRoom(index, { rate_plan_id: e.target.value })} {...aria}>
                                        {plans.length === 0 ? <option value="">{t('ui.bookings.no_rate_plans')}</option> : null}
                                        {plans.map((plan) => (
                                            <option key={plan.id} value={plan.id}>
                                                {planLabel(plan)}
                                            </option>
                                        ))}
                                    </select>
                                )}
                            </Field>
                            <Field label={t('ui.bookings.fields.adults')} error={error(`rooms.${index}.adults`)} required>
                                {(id, aria) => (
                                    <input id={id} type="number" inputMode="numeric" min={1} max={type?.max_adults} value={room.adults} onChange={(e) => setRoom(index, { adults: e.target.value })} {...aria} />
                                )}
                            </Field>
                            <Field label={t('ui.bookings.fields.children')} error={error(`rooms.${index}.children`)}>
                                {(id, aria) => (
                                    <input
                                        id={id}
                                        type="number"
                                        inputMode="numeric"
                                        min={0}
                                        max={type?.max_children}
                                        value={room.children}
                                        onChange={(e) => setRoom(index, { children: e.target.value })}
                                        {...aria}
                                    />
                                )}
                            </Field>
                        </div>
                        {priced ? (
                            <>
                                <ul className="night-list" aria-label={t('ui.bookings.nightly_prices')}>
                                    {priced.nights.map((night) => (
                                        <li key={night.date}>
                                            {fmt.stayDate(night.date, { weekday: 'short', day: 'numeric', month: 'short' })}
                                            <b>{fmt.money(night.price, quote.currency)}</b>
                                        </li>
                                    ))}
                                </ul>
                                {priced.warnings.length > 0 ? (
                                    <ul className="notice-list">
                                        {priced.warnings.map((warning) => (
                                            <li key={warning.code}>{warning.message}</li>
                                        ))}
                                    </ul>
                                ) : null}
                            </>
                        ) : null}
                    </fieldset>
                );
            })}

            <div className="chip-list">
                <Button variant="ghost" onClick={() => setRooms([...rooms, newRoom(roomTypes, ratePlans, rooms[0])])}>
                    <Plus size={14} strokeWidth={1.8} /> {t('ui.bookings.add_room')}
                </Button>
                {loading ? <span className="form-note">{t('ui.bookings.pricing')}</span> : null}
            </div>

            {quote?.errors?.length > 0 || errors.rooms ? (
                <ul className="notice-list" role="alert">
                    {(quote?.errors ?? []).map((problem, index) => (
                        <li key={index} className="is-error">
                            {problem.message}
                        </li>
                    ))}
                    {errors.rooms ? <li className="is-error">{errors.rooms}</li> : null}
                </ul>
            ) : null}

            {quote ? <QuoteTotals totals={quote} currency={quote.currency} /> : null}
        </div>
    );
}
