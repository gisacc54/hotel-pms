import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRightLeft, BedDouble, Ban, CalendarCog, CalendarPlus, DoorOpen, LogIn, LogOut, Mail, NotebookPen, Printer, ReceiptText, UserRound, UserX, Wallet } from 'lucide-react';
import { useState } from 'react';
import Button from '../../Components/Button';
import { Field } from '../../Components/Field';
import { SwitchField, TextAreaField } from '../../Components/FormFields';
import Modal from '../../Components/Modal';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { initials } from '../../lib/format';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import RoomPicker, { isReady } from './RoomPicker';
import { QuoteTotals, isZero, occupancyText, planLabel } from './RoomsEditor';

const DOT = {
    'booking.cancelled': 'var(--rose)',
    'booking.no_show': 'var(--amber)',
    'booking.checked_in': 'var(--blue)',
    'booking.checked_out': 'var(--ink-3)',
};

function DetailsDialog({ open, onClose, booking }) {
    const t = useT();
    const { data, setData, patch, processing, errors, clearErrors } = useForm({ arrival_time: booking.arrival_time ?? '', notes: booking.notes ?? '' });

    const close = () => {
        clearErrors();
        onClose();
    };

    return (
        <Modal
            open={open}
            onClose={close}
            title={t('ui.bookings.details.title')}
            description={t('ui.bookings.details.description')}
            footer={
                <>
                    <Button variant="ghost" onClick={close}>
                        {t('ui.actions.cancel')}
                    </Button>
                    <Button onClick={() => patch(`/admin/bookings/${booking.id}/details`, { preserveScroll: true, onSuccess: close })} disabled={processing}>
                        {t('ui.actions.save')}
                    </Button>
                </>
            }
        >
            <div className="form-grid-2">
                <Field label={t('ui.bookings.fields.arrival_time')} error={errors.arrival_time} hint={t('ui.bookings.hints.arrival_time')}>
                    {(id, aria) => <input id={id} type="time" value={data.arrival_time} onChange={(e) => setData('arrival_time', e.target.value)} {...aria} />}
                </Field>
            </div>
            <TextAreaField name="notes" label={t('ui.bookings.fields.notes')} hint={t('ui.bookings.hints.notes')} data={data} setData={setData} errors={errors} />
        </Modal>
    );
}

/** Cancel the booking (FR-4.8) or mark it no-show (FR-4.14): the policy fee, a waiver, a reason. */
function CancelDialog({ open, onClose, booking, fee, reasonRequired, noShow = false }) {
    const t = useT();
    const fmt = useFormat();
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ reason: '', waive_fee: false });
    const hasFee = !isZero(fee.amount);
    const mode = noShow ? 'no_show' : 'cancel';

    const close = () => {
        reset();
        clearErrors();
        onClose();
    };

    const terms =
        fee.note === 'ota'
            ? t('ui.bookings.cancel.ota_policy')
            : hasFee
              ? t('ui.bookings.cancel.policy', { policies: fee.policies.join(', ') })
              : fee.free_until
                ? t('ui.bookings.cancel.free_until', { date: fmt.stayDate(fee.free_until) })
                : t('ui.bookings.cancel.free');

    return (
        <Modal
            open={open}
            onClose={close}
            title={t(`ui.bookings.${mode}.title`, { number: booking.number })}
            description={t(`ui.bookings.${mode}.description`)}
            footer={
                <>
                    <Button variant="ghost" onClick={close}>
                        {t('ui.bookings.cancel.keep')}
                    </Button>
                    <Button variant="danger" onClick={() => post(`/admin/bookings/${booking.id}/${noShow ? 'no-show' : 'cancel'}`, { preserveScroll: true, onSuccess: close })} disabled={processing}>
                        {t(`ui.bookings.${mode}.confirm`)}
                    </Button>
                </>
            }
        >
            <div className="quote-total">
                <div className="is-total">
                    <span>{t(`ui.bookings.${mode}.fee`)}</span>
                    <span>{fmt.money(hasFee && data.waive_fee ? '0' : fee.amount, booking.currency)}</span>
                </div>
            </div>
            <p className="form-note">{terms}</p>
            {hasFee ? <SwitchField name="waive_fee" label={t('ui.bookings.cancel.waive')} hint={t('ui.bookings.cancel.waive_hint')} data={data} setData={setData} errors={errors} /> : null}
            {noShow ? null : (
                <TextAreaField
                    name="reason"
                    label={t('ui.bookings.cancel.reason')}
                    hint={reasonRequired ? t('ui.bookings.cancel.reason_required') : t('ui.bookings.cancel.reason_optional')}
                    required={reasonRequired}
                    maxLength={500}
                    data={data}
                    setData={setData}
                    errors={errors}
                />
            )}
        </Modal>
    );
}

/**
 * Check-out (FR-5.4, FR-5.5): the balance still owed is shown; it blocks the check-out unless the
 * user may check out with a balance and confirms it. The server applies the same rule (after an
 * early departure has taken the unused nights off the bill).
 */
function CheckOutDialog({ open, onClose, booking, guest, early, bill, canOverride }) {
    const t = useT();
    const fmt = useFormat();
    const [processing, setProcessing] = useState(false);
    const [allowBalance, setAllowBalance] = useState(false);
    const owes = !isZero(bill.balance) && !bill.balance.startsWith('-');
    const blocked = owes && !early && (!canOverride || !allowBalance);

    const confirm = () =>
        router.post(
            `/admin/bookings/${booking.id}/check-out`,
            { allow_balance: allowBalance },
            { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: onClose },
        );

    return (
        <Modal
            open={open}
            onClose={onClose}
            title={t('ui.stays.check_out_title', { name: guest.name })}
            description={t('ui.stays.check_out_description')}
            footer={
                <>
                    <Button variant="ghost" onClick={onClose}>
                        {t('ui.actions.cancel')}
                    </Button>
                    <Button onClick={confirm} disabled={processing || blocked}>
                        <LogOut size={15} strokeWidth={1.8} /> {t('ui.stays.check_out')}
                    </Button>
                </>
            }
        >
            {early ? (
                <ul className="notice-list">
                    <li>{t('ui.stays.early_departure', { date: fmt.stayDate(booking.departure) })}</li>
                </ul>
            ) : null}
            <div className="quote-total">
                <div>
                    <span>{t('ui.billing.totals.total')}</span>
                    <span>{fmt.money(bill.total, booking.currency)}</span>
                </div>
                <div>
                    <span>{t('ui.billing.totals.paid')}</span>
                    <span>{fmt.money(bill.paid, booking.currency)}</span>
                </div>
                <div className="is-total">
                    <span>{t('ui.billing.totals.balance')}</span>
                    <span>{fmt.money(owes ? bill.balance : '0', booking.currency)}</span>
                </div>
            </div>
            {owes ? (
                <>
                    <p className="form-note">{early ? t('ui.stays.balance_after_early') : canOverride ? t('ui.stays.balance_manager') : t('ui.stays.balance_blocked')}</p>
                    <div className="chip-list">
                        <Button variant="ghost" href={`/admin/bookings/${booking.id}/bill`}>
                            <Wallet size={14} strokeWidth={1.8} /> {t('ui.stays.take_payment')}
                        </Button>
                    </div>
                    {canOverride ? (
                        <label className="chip-list" style={{ marginTop: 10, fontSize: 13 }}>
                            <input type="checkbox" checked={allowBalance} onChange={(e) => setAllowBalance(e.target.checked)} /> {t('ui.stays.allow_balance')}
                        </label>
                    ) : null}
                </>
            ) : (
                <p className="form-note">{t('ui.stays.bill_settled')}</p>
            )}
        </Modal>
    );
}

/** Assign a room before arrival, move an in-house guest, or extend the stay (FR-4.12, FR-5.5). */
function RoomDialog({ mode, room, onClose, booking, ratePlans, stay, canOverride }) {
    const t = useT();
    const { data, setData, post, processing, errors, clearErrors, transform } = useForm({
        room_id: String(mode === 'assign' ? (room.choice.current?.id ?? room.choice.suggested_room_id ?? '') : ''),
        reason: '',
        rate_plan_id: '',
        override: false,
        departure: '',
    });
    const option = room.choice.options.find((candidate) => String(candidate.id) === String(data.room_id));
    const plans = option ? ratePlans.filter((plan) => plan.room_type_id === option.type_id) : [];

    const close = () => {
        clearErrors();
        onClose();
    };

    const submit = () => {
        const url = `/admin/booking-rooms/${room.id}/${mode}`;
        const payload = mode === 'extend' ? { departure: data.departure } : mode === 'move' ? { room_id: data.room_id, reason: data.reason, rate_plan_id: data.rate_plan_id, override: data.override } : { room_id: data.room_id };
        transform(() => payload);
        post(url, { preserveScroll: true, onSuccess: close });
    };

    const nextDay = (date) => {
        const [y, m, d] = date.split('-').map(Number);
        const next = new Date(Date.UTC(y, m - 1, d + 1));

        return next.toISOString().slice(0, 10);
    };

    return (
        <Modal
            open
            onClose={close}
            title={t(`ui.stays.${mode}.title`, { number: booking.number })}
            description={t(`ui.stays.${mode}.description`)}
            footer={
                <>
                    <Button variant="ghost" onClick={close}>
                        {t('ui.actions.cancel')}
                    </Button>
                    <Button onClick={submit} disabled={processing}>
                        {t(`ui.stays.${mode}.confirm`)}
                    </Button>
                </>
            }
        >
            {mode === 'extend' ? (
                <div className="form-grid-2">
                    <Field label={t('ui.stays.extend.departure')} error={errors.departure} hint={t('ui.stays.extend.now', { date: room.departure })} required>
                        {(id, aria) => <input id={id} type="date" min={nextDay(room.departure)} max={stay.last_departure} value={data.departure} onChange={(e) => setData('departure', e.target.value)} {...aria} />}
                    </Field>
                </div>
            ) : (
                <>
                    <RoomPicker choice={room.choice} value={data.room_id} onChange={(value) => setData({ ...data, room_id: value, rate_plan_id: '', override: false })} error={errors.room_id} />
                    {mode === 'move' ? (
                        <>
                            <TextAreaField name="reason" label={t('ui.stays.move.reason')} required maxLength={255} rows={2} data={data} setData={setData} errors={errors} />
                            {option && !option.same_type ? (
                                <Field label={t('ui.stays.move.prices')} error={errors.rate_plan_id} hint={t('ui.stays.move.prices_hint')}>
                                    {(id, aria) => (
                                        <select id={id} value={data.rate_plan_id} onChange={(e) => setData('rate_plan_id', e.target.value)} {...aria}>
                                            <option value="">{t('ui.stays.move.keep_prices')}</option>
                                            {plans.map((plan) => (
                                                <option key={plan.id} value={plan.id}>
                                                    {t('ui.stays.move.reprice_with', { plan: plan.name })}
                                                </option>
                                            ))}
                                        </select>
                                    )}
                                </Field>
                            ) : null}
                            {option && !isReady(option.status) ? (
                                canOverride ? (
                                    <SwitchField name="override" label={t('ui.stays.override')} hint={t('ui.stays.override_hint')} data={data} setData={setData} errors={errors} />
                                ) : (
                                    <ul className="notice-list">
                                        <li>{t('ui.stays.not_ready', { rooms: option.number })}</li>
                                    </ul>
                                )
                            ) : null}
                        </>
                    ) : null}
                </>
            )}
        </Modal>
    );
}

function RoomCard({ room, currency, numbered, actions }) {
    const t = useT();
    const fmt = useFormat();
    const cancelled = room.status !== 'active';

    return (
        <section className="card" style={cancelled ? { opacity: 0.6 } : undefined}>
            <header className="card-head">
                <div className="card-head-l">
                    <BedDouble size={16} strokeWidth={1.7} />
                    {numbered ? <span className="count-pill">{room.position}</span> : null}
                    <h2>{room.room_type?.name}</h2>
                    <span className="cell-tag tag-mute">{room.room_type?.code}</span>
                    {cancelled ? <span className="cell-tag tag-danger">{t('ui.bookings.room_cancelled')}</span> : null}
                </div>
                <div className="card-head-r chip-list">
                    {actions}
                    {room.assignments.length > 0 ? (
                        room.assignments.map((assignment) => (
                            <span key={assignment.id} className="kvchip">
                                {t('ui.bookings.room_label', { number: assignment.room.number })}
                                <StatusBadge value={assignment.room.housekeeping_status} map="room_status" />
                            </span>
                        ))
                    ) : (
                        <span className="cell-tag tag-warn">{t('ui.bookings.unassigned')}</span>
                    )}
                </div>
            </header>
            <div className="card-pad">
                <div className="chip-list">
                    <span className="kvchip">
                        {fmt.stayDate(room.arrival, { day: 'numeric', month: 'short' })} – {fmt.stayDate(room.departure, { day: 'numeric', month: 'short', year: 'numeric' })}
                    </span>
                    <span className="kvchip">{planLabel(room.rate_plan)}</span>
                    <span className="kvchip">{occupancyText(t, room.adults, room.children)}</span>
                </div>
                {room.nights.length > 0 ? (
                    <ul className="night-list" aria-label={t('ui.bookings.nightly_prices')}>
                        {room.nights.map((night) => (
                            <li key={night.date}>
                                {fmt.stayDate(night.date, { weekday: 'short', day: 'numeric', month: 'short' })}
                                <b>{fmt.money(night.price, currency)}</b>
                            </li>
                        ))}
                    </ul>
                ) : null}
                <div className="quote-total">
                    <div>
                        <span>{t('ui.bookings.totals.room')}</span>
                        <b>{fmt.money(room.amount, currency)}</b>
                    </div>
                </div>
            </div>
        </section>
    );
}

/**
 * Booking details (FR-4.6), after the template's profile and audit screens: status, guest, rooms
 * with their nightly prices, totals, payment terms, notes and the full history from the activity
 * log. Changes, cancellation and check-in/out actions arrive with their own steps.
 */
export default function BookingsShow({ booking, guest, rooms, totals, bill, history, fees, can, stay, ratePlans }) {
    const t = useT();
    const fmt = useFormat();
    const [dialog, setDialog] = useState(null);
    const [roomDialog, setRoomDialog] = useState(null);
    const live = ['confirmed', 'checked_in'].includes(booking.status);
    const canConfirm = can.manage && live && !booking.is_ota && guest.email;

    const menu = [
        can.registration_card ? { key: 'card', label: t('ui.stays.registration_card'), icon: Printer, href: `/admin/bookings/${booking.id}/registration-card`, external: true } : null,
        can.edit_details ? { key: 'details', label: t('ui.bookings.details.action'), icon: NotebookPen, onClick: () => setDialog('details') } : null,
        canConfirm
            ? {
                  key: 'confirmation',
                  label: booking.confirmation_sent_at ? t('ui.bookings.resend_confirmation') : t('ui.bookings.send_confirmation'),
                  icon: Mail,
                  onClick: () => router.post(`/admin/bookings/${booking.id}/confirmation`, {}, { preserveScroll: true }),
              }
            : null,
        can.mark_no_show ? { key: 'no_show', label: t('ui.bookings.no_show.action'), icon: UserX, danger: true, onClick: () => setDialog('no_show') } : null,
        can.cancel_booking ? { key: 'cancel', label: t('ui.bookings.cancel.action'), icon: Ban, danger: true, onClick: () => setDialog('cancel') } : null,
    ].filter(Boolean);

    return (
        <>
            <Head title={`${booking.number} · ${guest.name}`} />
            <PageHeader
                eyebrow={t('ui.bookings.eyebrow', { number: booking.number })}
                eyebrowMuted={t('ui.bookings.created', { date: fmt.dateTime(booking.created_at), name: booking.created_by ?? t('ui.bookings.channel') })}
                title={guest.name}
                subtitle={`${fmt.stayDate(booking.arrival)} – ${fmt.stayDate(booking.departure)} · ${t.choice('ui.bookings.nights', booking.nights, { count: fmt.number(booking.nights) })}`}
                primaryAction={
                    <div className="chip-list">
                        {can.check_in ? (
                            <Button href={`/admin/bookings/${booking.id}/check-in`}>
                                <LogIn size={15} strokeWidth={1.8} /> {t('ui.stays.check_in')}
                            </Button>
                        ) : null}
                        {can.check_out ? (
                            <Button onClick={() => setDialog('check_out')}>
                                <LogOut size={15} strokeWidth={1.8} /> {t('ui.stays.check_out')}
                            </Button>
                        ) : null}
                        <Button variant="ghost" href={`/admin/bookings/${booking.id}/bill`}>
                            <ReceiptText size={15} strokeWidth={1.8} /> {t('ui.billing.open')}
                        </Button>
                        {can.change_stay ? (
                            <Button variant="ghost" href={`/admin/bookings/${booking.id}/edit`}>
                                <CalendarCog size={15} strokeWidth={1.8} /> {t('ui.bookings.edit.action')}
                            </Button>
                        ) : null}
                        {menu.length > 0 ? <RowMenu title={booking.number} subtitle={guest.name} items={menu} /> : null}
                    </div>
                }
            />

            <div className="chip-list" style={{ marginBottom: 14 }}>
                <StatusBadge value={booking.status} map="booking_status" />
                <StatusBadge value={booking.source} map="booking_source" />
                <StatusBadge value={booking.payment_status} map="payment_status" />
                {booking.is_ota ? (
                    <span className="kvchip">
                        {booking.ota_name} <b className="mono">{booking.ota_reservation_code}</b>
                    </span>
                ) : null}
                {booking.confirmation_sent_at ? <span className="kvchip">{t('ui.bookings.confirmation_sent', { date: fmt.dateTime(booking.confirmation_sent_at) })}</span> : null}
            </div>

            {booking.status === 'cancelled' ? (
                <div className="callout callout-warn" style={{ marginBottom: 14 }}>
                    {t('ui.bookings.cancelled_notice', { date: fmt.dateTime(booking.cancelled_at) })}
                    {booking.cancellation_reason ? ` ${booking.cancellation_reason}` : ''}
                </div>
            ) : null}
            {booking.is_ota ? (
                <div className="callout" style={{ marginBottom: 14 }}>
                    {t('ui.bookings.ota_notice')}
                </div>
            ) : null}

            <div className="booking-grid">
                <div>
                    {rooms.map((room) => (
                        <RoomCard
                            key={room.id}
                            room={room}
                            currency={booking.currency}
                            numbered={rooms.length > 1}
                            actions={
                                room.choice ? (
                                    <>
                                        {can.assign_room ? (
                                            <button type="button" className="link-btn" onClick={() => setRoomDialog({ mode: 'assign', room })}>
                                                <DoorOpen size={13} strokeWidth={1.8} /> {room.choice.current ? t('ui.stays.assign.change') : t('ui.stays.assign.action')}
                                            </button>
                                        ) : null}
                                        {can.assign_room && room.choice.current ? (
                                            <button type="button" className="link-btn" onClick={() => router.delete(`/admin/booking-rooms/${room.id}/assignment`, { preserveScroll: true })}>
                                                {t('ui.stays.assign.remove')}
                                            </button>
                                        ) : null}
                                        {can.move_room ? (
                                            <button type="button" className="link-btn" onClick={() => setRoomDialog({ mode: 'move', room })}>
                                                <ArrowRightLeft size={13} strokeWidth={1.8} /> {t('ui.stays.move.action')}
                                            </button>
                                        ) : null}
                                        {can.extend ? (
                                            <button type="button" className="link-btn" onClick={() => setRoomDialog({ mode: 'extend', room })}>
                                                <CalendarPlus size={13} strokeWidth={1.8} /> {t('ui.stays.extend.action')}
                                            </button>
                                        ) : null}
                                    </>
                                ) : null
                            }
                        />
                    ))}

                    <section className="card">
                        <header className="card-head">
                            <div className="card-head-l">
                                <h2>{t('ui.bookings.history')}</h2>
                                <span className="count-pill">{history.length}</span>
                            </div>
                        </header>
                        <ul className="feed">
                            {history.map((entry) => (
                                <li key={entry.id}>
                                    <span className="feed-dot" style={{ background: DOT[entry.event] ?? 'var(--g-600)' }} />
                                    <div className="feed-l">
                                        <div className="feed-t">{entry.label}</div>
                                        <div className="feed-s">{entry.user ?? t('ui.bookings.channel')}</div>
                                    </div>
                                    <div className="feed-r dim">{fmt.dateTime(entry.created_at)}</div>
                                </li>
                            ))}
                        </ul>
                    </section>
                </div>

                <aside className="booking-aside">
                    <section className="card">
                        <header className="card-head">
                            <div className="card-head-l">
                                <UserRound size={16} strokeWidth={1.7} />
                                <h2>{t('ui.bookings.fields.guest')}</h2>
                            </div>
                        </header>
                        <div className="card-pad">
                            <Link href={`/admin/guests/${guest.id}`} className="id-cell">
                                <span className="avatar">{initials(guest.name)}</span>
                                <span className="id-cell-text">
                                    <span className="id-cell-name">{guest.name}</span>
                                    <span className="id-cell-sub">{[guest.email, guest.phone].filter(Boolean).join(' · ') || '—'}</span>
                                </span>
                            </Link>
                        </div>
                    </section>

                    <section className="card">
                        <header className="card-head">
                            <div className="card-head-l">
                                <h2>{t('ui.bookings.stay')}</h2>
                            </div>
                        </header>
                        <dl className="kv-list">
                            <div>
                                <dt>{t('ui.bookings.fields.arrival')}</dt>
                                <dd>{fmt.stayDate(booking.arrival)}</dd>
                            </div>
                            <div>
                                <dt>{t('ui.bookings.fields.departure')}</dt>
                                <dd>{fmt.stayDate(booking.departure)}</dd>
                            </div>
                            <div>
                                <dt>{t('ui.bookings.fields.arrival_time')}</dt>
                                <dd>{booking.arrival_time ?? '—'}</dd>
                            </div>
                            <div>
                                <dt>{t('ui.bookings.fields.guests')}</dt>
                                <dd>{occupancyText(t, booking.adults, booking.children)}</dd>
                            </div>
                        </dl>
                    </section>

                    <section className="card">
                        <header className="card-head">
                            <div className="card-head-l">
                                <h2>{t('ui.bookings.payment')}</h2>
                            </div>
                        </header>
                        <div className="card-pad">
                            <QuoteTotals totals={totals} currency={booking.currency} />
                            {booking.cancellation_fee !== null && ['cancelled', 'no_show'].includes(booking.status) ? (
                                <div className="quote-total">
                                    <div className="is-total">
                                        <span>{t(booking.status === 'no_show' ? 'ui.bookings.no_show.fee' : 'ui.bookings.cancel.fee')}</span>
                                        <span>{fmt.money(booking.cancellation_fee, booking.currency)}</span>
                                    </div>
                                </div>
                            ) : null}
                            <div className="chip-list">
                                <span className="kvchip">{t(`enums.payment_collect.${booking.payment_collect}`)}</span>
                            </div>
                        </div>
                    </section>

                    <section className="card">
                        <header className="card-head">
                            <div className="card-head-l">
                                <ReceiptText size={16} strokeWidth={1.7} />
                                <h2>{t('ui.billing.title')}</h2>
                                {bill.count > 1 ? <span className="count-pill">{bill.count}</span> : null}
                            </div>
                        </header>
                        <div className="card-pad">
                            <div className="quote-total">
                                <div>
                                    <span>{t('ui.billing.totals.total')}</span>
                                    <span>{fmt.money(bill.total, booking.currency)}</span>
                                </div>
                                {!isZero(bill.prepaid) ? (
                                    <div>
                                        <span>{t('ui.billing.totals.prepaid', { ota: booking.ota_name ?? 'OTA' })}</span>
                                        <span>{fmt.money(bill.prepaid, booking.currency)}</span>
                                    </div>
                                ) : null}
                                <div>
                                    <span>{t('ui.billing.totals.paid')}</span>
                                    <span>{fmt.money(bill.paid, booking.currency)}</span>
                                </div>
                                <div className="is-total">
                                    <span>{bill.balance.startsWith('-') ? t('ui.billing.totals.credit') : t('ui.billing.totals.balance')}</span>
                                    <span>{fmt.money(bill.balance.replace(/^-/, ''), booking.currency)}</span>
                                </div>
                            </div>
                            <Button variant="ghost" href={`/admin/bookings/${booking.id}/bill`}>
                                <ReceiptText size={14} strokeWidth={1.8} /> {t('ui.billing.open')}
                            </Button>
                        </div>
                    </section>

                    {booking.notes ? (
                        <section className="card">
                            <header className="card-head">
                                <div className="card-head-l">
                                    <h2>{t('ui.bookings.fields.notes')}</h2>
                                </div>
                            </header>
                            <div className="card-pad" style={{ whiteSpace: 'pre-line', fontSize: 13 }}>
                                {booking.notes}
                            </div>
                        </section>
                    ) : null}
                </aside>
            </div>

            {can.edit_details ? <DetailsDialog open={dialog === 'details'} onClose={() => setDialog(null)} booking={booking} /> : null}
            {can.cancel_booking && fees ? (
                <CancelDialog open={dialog === 'cancel'} onClose={() => setDialog(null)} booking={booking} fee={fees.cancel} reasonRequired={!can.cancel_without_reason} />
            ) : null}
            {can.mark_no_show && fees ? <CancelDialog open={dialog === 'no_show'} onClose={() => setDialog(null)} booking={booking} fee={fees.no_show} noShow /> : null}
            {can.check_out ? (
                <CheckOutDialog open={dialog === 'check_out'} onClose={() => setDialog(null)} booking={booking} guest={guest} early={stay.early_departure} bill={bill} canOverride={can.check_out_with_balance} />
            ) : null}
            {roomDialog ? (
                <RoomDialog
                    key={`${roomDialog.mode}-${roomDialog.room.id}`}
                    mode={roomDialog.mode}
                    room={roomDialog.room}
                    onClose={() => setRoomDialog(null)}
                    booking={booking}
                    ratePlans={ratePlans}
                    stay={stay}
                    canOverride={can.override_room_status}
                />
            ) : null}
        </>
    );
}

BookingsShow.layout = (page) => <AdminLayout>{page}</AdminLayout>;
