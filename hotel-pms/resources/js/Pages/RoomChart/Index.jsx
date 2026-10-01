import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-react';
import { Fragment, useState } from 'react';
import { toast } from 'sonner';
import Button from '../../Components/Button';
import { TextAreaField } from '../../Components/FormFields';
import Modal from '../../Components/Modal';
import PageHeader from '../../Components/PageHeader';
import { statusLabel } from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import { buildUrl } from '../../lib/usePopover';

function addDays(date, days) {
    const [y, m, d] = date.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d + days)).toISOString().slice(0, 10);
}

const dayIndex = (dates, date) => {
    const index = dates.indexOf(date);

    return index === -1 ? (date < dates[0] ? 0 : dates.length) : index;
};

/** Where a stay or block sits in the visible days: first column and number of columns (clipped). */
function placement(dates, start, end) {
    const from = Math.max(0, dayIndex(dates, start));
    const to = Math.min(dates.length, end > dates[dates.length - 1] ? dates.length : dayIndex(dates, end));

    return { from, span: Math.max(1, to - from), clippedStart: start < dates[0], clippedEnd: end > addDays(dates[dates.length - 1], 1) };
}

/** Stack items that overlap in time into lanes (for the unassigned row). */
function lanes(items) {
    const ends = [];

    return items.map((item) => {
        let lane = ends.findIndex((end) => end <= item.start);

        if (lane === -1) {
            lane = ends.length;
            ends.push(item.end);
        } else {
            ends[lane] = item.end;
        }

        return { ...item, lane };
    });
}

function Bar({ item, dates, draggable, onDragStart, t }) {
    const { from, span, clippedStart, clippedEnd } = placement(dates, item.start, item.end);
    const style = { gridColumn: `${from + 1} / span ${span}`, gridRow: (item.lane ?? 0) + 1 };

    if (item.kind === 'block') {
        return (
            <div className="rc-bar is-block" style={style} title={item.block.reason}>
                <span className="rc-bar-text">{item.block.reason}</span>
            </div>
        );
    }

    const booking = item.booking;

    return (
        <Link
            href={`/admin/bookings/${booking.id}`}
            className={`rc-bar is-${booking.status}${clippedStart ? ' is-clipped-start' : ''}${clippedEnd ? ' is-clipped-end' : ''}`}
            style={style}
            draggable={draggable}
            onDragStart={(e) => {
                e.dataTransfer.setData('text/plain', String(booking.booking_room_id));
                e.dataTransfer.effectAllowed = 'move';
                onDragStart(item);
            }}
            title={`${booking.guest} · ${booking.number} · ${statusLabel(t, 'booking_status', booking.status)}`}
        >
            <span className="rc-bar-text">
                <b>{booking.guest}</b> {booking.number}
            </span>
        </Link>
    );
}

/**
 * Room chart (FR-4.12): every room by day with its stays (by status) and blocks, and a lane per
 * room type for booked rooms that have no room yet. Drag a stay onto another room to move it with
 * the same dates: before arrival it is reassigned; an in-house guest is moved from today, with a
 * reason. The server checks every move (free room, availability, room status).
 */
export default function RoomChartIndex({ rooms, segments, unassigned, range, can }) {
    const t = useT();
    const fmt = useFormat();
    const [dragging, setDragging] = useState(null);
    const [over, setOver] = useState(null);
    const [move, setMove] = useState(null);
    const [reason, setReason] = useState({ reason: '' });
    const [processing, setProcessing] = useState(false);
    const { dates } = range;

    const go = (from, days = range.days) => router.get(buildUrl('/admin/room-chart', { from, days }), {}, { preserveScroll: true, preserveState: true, replace: true });

    const canDrag = (booking) => (booking.status === 'confirmed' && can.assign) || (booking.status === 'checked_in' && can.move);

    const send = (url, payload) =>
        router.post(url, payload, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setMove(null),
            onError: (errors) => toast.error(Object.values(errors)[0] ?? t('ui.room_chart.failed')),
        });

    const drop = (room) => {
        const item = dragging;
        setDragging(null);
        setOver(null);

        if (!item || item.room_id === room.id) {
            return;
        }

        if (item.booking.status === 'checked_in') {
            setReason({ reason: '' });
            setMove({ item, room });

            return;
        }

        send(`/admin/booking-rooms/${item.booking.booking_room_id}/assign`, { room_id: room.id });
    };

    const types = [];

    rooms.forEach((room) => {
        const group = types.find((type) => type.id === room.type_id);

        if (group) {
            group.rooms.push(room);
        } else {
            types.push({ id: room.type_id, name: room.type_name, code: room.type_code, rooms: [room] });
        }
    });

    const columns = { gridTemplateColumns: `repeat(${dates.length}, var(--rc-day))` };

    return (
        <>
            <Head title={t('ui.room_chart.title')} />
            <PageHeader title={t('ui.room_chart.title')} subtitle={t('ui.room_chart.subtitle')} />

            <section className="card cal-card">
                <div className="cal-toolbar">
                    <div className="chip-list">
                        <Button variant="ghost" onClick={() => go(addDays(range.from, -range.days))} aria-label={t('ui.room_chart.back')}>
                            <ChevronsLeft size={15} strokeWidth={1.8} />
                        </Button>
                        <Button variant="ghost" onClick={() => go(addDays(range.from, -1))} aria-label={t('ui.room_chart.back_day')}>
                            <ChevronLeft size={15} strokeWidth={1.8} />
                        </Button>
                        <Button variant="ghost" onClick={() => go(addDays(range.today, -1))}>
                            <CalendarDays size={15} strokeWidth={1.8} /> {t('ui.calendar.nav.today')}
                        </Button>
                        <Button variant="ghost" onClick={() => go(addDays(range.from, 1))} aria-label={t('ui.room_chart.forward_day')}>
                            <ChevronRight size={15} strokeWidth={1.8} />
                        </Button>
                        <Button variant="ghost" onClick={() => go(addDays(range.from, range.days))} aria-label={t('ui.room_chart.forward')}>
                            <ChevronsRight size={15} strokeWidth={1.8} />
                        </Button>
                        <input type="date" className="cal-date" aria-label={t('ui.calendar.nav.go_to')} value={range.from} onChange={(e) => e.target.value && go(e.target.value)} />
                    </div>
                    <div className="chip-list" role="group" aria-label={t('ui.calendar.nav.window')}>
                        {range.options.map((size) => (
                            <button key={size} type="button" className={`chip-toggle${range.days === size ? ' is-on' : ''}`} aria-pressed={range.days === size} onClick={() => go(range.from, size)}>
                                {t('ui.calendar.nav.days', { count: size })}
                            </button>
                        ))}
                    </div>
                </div>

                {rooms.length === 0 ? (
                    <p className="form-note cal-empty">
                        {t('ui.room_chart.empty')} <Link href="/admin/rooms">{t('ui.nav.rooms')}</Link>
                    </p>
                ) : (
                    <div className="cal-scroll">
                        <div className="rc" style={{ '--rc-days': dates.length }}>
                            <div className="rc-row rc-head">
                                <div className="rc-label">{t('ui.room_chart.room')}</div>
                                <div className="rc-days" style={columns}>
                                    {dates.map((date) => {
                                        const weekday = new Date(`${date}T00:00:00Z`).getUTCDay();

                                        return (
                                            <div key={date} className={`rc-day${date === range.today ? ' is-today' : ''}${weekday === 0 || weekday === 6 ? ' is-weekend' : ''}`}>
                                                <span>{fmt.stayDate(date, { weekday: 'short' })}</span>
                                                <b>{fmt.stayDate(date, { day: 'numeric' })}</b>
                                                <span>{fmt.stayDate(date, { month: 'short' })}</span>
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>

                            {types.map((type) => {
                                const waiting = lanes(unassigned.filter((item) => item.type_id === type.id).map((item) => ({ ...item, kind: 'booking', room_id: null })));
                                const laneCount = Math.max(1, ...waiting.map((item) => item.lane + 1));

                                return (
                                    <Fragment key={type.id}>
                                        <div className="rc-row rc-type">
                                            <div className="rc-label">
                                                <b>{type.name}</b> <span className="cell-tag tag-mute">{type.code}</span>
                                            </div>
                                            <div className="rc-days" style={columns} />
                                        </div>
                                        {waiting.length > 0 ? (
                                            <div className="rc-row rc-unassigned">
                                                <div className="rc-label">
                                                    <span className="dim">{t('ui.room_chart.unassigned')}</span> <span className="count-pill">{waiting.length}</span>
                                                </div>
                                                <div className="rc-days rc-track" style={{ ...columns, gridTemplateRows: `repeat(${laneCount}, var(--rc-lane))` }}>
                                                    {waiting.map((item) => (
                                                        <Bar key={item.booking_room_id} item={item} dates={dates} draggable={canDrag(item.booking)} onDragStart={setDragging} t={t} />
                                                    ))}
                                                </div>
                                            </div>
                                        ) : null}
                                        {type.rooms.map((room) => (
                                            <div
                                                key={room.id}
                                                className={`rc-row${over === room.id ? ' is-over' : ''}`}
                                                onDragOver={(e) => {
                                                    if (dragging) {
                                                        e.preventDefault();
                                                        setOver(room.id);
                                                    }
                                                }}
                                                onDragLeave={() => setOver((current) => (current === room.id ? null : current))}
                                                onDrop={(e) => {
                                                    e.preventDefault();
                                                    drop(room);
                                                }}
                                            >
                                                <div className="rc-label">
                                                    <span className={`rc-dot is-${room.status}`} title={statusLabel(t, 'room_status', room.status)} />
                                                    <b>{room.number}</b>
                                                    {room.floor ? <span className="dim">{t('ui.rooms.floor_label', { floor: room.floor })}</span> : null}
                                                </div>
                                                <div className="rc-days rc-track" style={columns}>
                                                    {segments
                                                        .filter((segment) => segment.room_id === room.id)
                                                        .map((segment) => (
                                                            <Bar key={segment.id} item={segment} dates={dates} draggable={segment.booking ? canDrag(segment.booking) : false} onDragStart={setDragging} t={t} />
                                                        ))}
                                                </div>
                                            </div>
                                        ))}
                                    </Fragment>
                                );
                            })}
                        </div>
                    </div>
                )}

                <div className="card-foot">
                    <div className="chip-list">
                        {['confirmed', 'checked_in', 'checked_out'].map((status) => (
                            <span key={status} className="rc-legend">
                                <span className={`rc-swatch is-${status}`} /> {statusLabel(t, 'booking_status', status)}
                            </span>
                        ))}
                        <span className="rc-legend">
                            <span className="rc-swatch is-block" /> {t('ui.room_chart.blocked')}
                        </span>
                    </div>
                    <span>{can.assign || can.move ? t('ui.room_chart.drag_hint') : null}</span>
                </div>
            </section>

            {move ? (
                <Modal
                    open
                    onClose={() => setMove(null)}
                    title={t('ui.room_chart.move_title', { guest: move.item.booking.guest, room: move.room.number })}
                    description={t('ui.stays.move.description')}
                    footer={
                        <>
                            <Button variant="ghost" onClick={() => setMove(null)}>
                                {t('ui.actions.cancel')}
                            </Button>
                            <Button disabled={processing || reason.reason.trim() === ''} onClick={() => send(`/admin/booking-rooms/${move.item.booking.booking_room_id}/move`, { room_id: move.room.id, reason: reason.reason })}>
                                {t('ui.stays.move.confirm')}
                            </Button>
                        </>
                    }
                >
                    <TextAreaField name="reason" label={t('ui.stays.move.reason')} required maxLength={255} rows={2} data={reason} setData={(name, value) => setReason({ [name]: value })} errors={{}} />
                </Modal>
            ) : null}
        </>
    );
}

RoomChartIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
