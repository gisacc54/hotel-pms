import { Head, Link, router, usePage } from '@inertiajs/react';
import { BedDouble, CalendarPlus, Check, ChevronRight, DoorOpen, Hotel, ListChecks, LogIn, LogOut, Percent, ReceiptText, Sparkles, SprayCan, Tags, UserRound, Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import Button from '../Components/Button';
import StatusBadge from '../Components/StatusBadge';
import AdminLayout from '../Layouts/AdminLayout';
import { hotelHour, hotelToday, initials } from '../lib/format';
import { useT } from '../lib/i18n';
import { useCan } from '../lib/permissions';
import { useFormat } from '../lib/useFormat';

// Setup steps, each shown only to users who may open it.
const SETUP_ITEMS = [
    { key: 'hotel', href: '/admin/settings/hotel', icon: Hotel, permission: 'hotel_settings.manage' },
    { key: 'users', href: '/admin/users', icon: Users, permission: 'users.manage' },
    { key: 'room_types', href: '/admin/room-types', icon: BedDouble, permission: 'room_types.manage' },
    { key: 'rooms', href: '/admin/rooms', icon: DoorOpen, permission: 'rooms.manage' },
    { key: 'rate_plans', href: '/admin/rate-plans', icon: Tags, permission: 'rate_plans.manage' },
    { key: 'taxes', href: '/admin/taxes', icon: Percent, permission: 'taxes.manage' },
];

const percentOf = (part, whole) => (whole > 0 ? Math.round((part * 100) / whole) : 0);

/** The current time, refreshed every 30 seconds so the header clock never goes stale. */
function useClock() {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = setInterval(() => setNow(new Date()), 30_000);

        return () => clearInterval(timer);
    }, []);

    return now;
}

/** Today's front-desk progress (arrivals checked in and departures checked out), after the template's season card. */
function FrontDeskCard({ counts, checkOutTime }) {
    const t = useT();
    const fmt = useFormat();
    const done = counts.arrivals_done + counts.departures_done;
    const total = counts.arrivals + counts.departures;
    const left = total - done;
    const values = { done: fmt.number(done), total: fmt.number(total) };

    return (
        <div className="dash-season-card">
            <div className="dash-season-eyebrow">{t('ui.dashboard.front_desk.title')}</div>
            <div className="dash-season-name">{total > 0 ? t('ui.dashboard.front_desk.done', values) : t('ui.dashboard.front_desk.quiet')}</div>
            {total > 0 ? (
                <div className="dash-season-bar" role="progressbar" aria-valuemin={0} aria-valuemax={total} aria-valuenow={done} aria-label={t('ui.dashboard.front_desk.progress', values)}>
                    <span style={{ width: `${percentOf(done, total)}%` }} />
                </div>
            ) : null}
            <div className="dash-season-foot">
                <span className="dim">
                    {total === 0 ? null : left > 0 ? t.rich('ui.dashboard.front_desk.left', { count: <b>{fmt.number(left)}</b> }) : t('ui.dashboard.front_desk.all_done')}
                </span>
                {checkOutTime ? <span className="dim">{t('ui.dashboard.front_desk.check_out', { time: checkOutTime })}</span> : null}
            </div>
        </div>
    );
}

/**
 * The page header, after the template's dashboard hero: a greeting on the hotel's clock with the
 * date and time, and on the right today's front-desk progress and the New booking button.
 */
function DashboardHero({ today, checkOutTime }) {
    const t = useT();
    const fmt = useFormat();
    const can = useCan();
    const now = useClock();
    const { auth, hotel } = usePage().props;
    const name = (auth?.user?.name ?? '').split(' ')[0];
    const hour = hotelHour(fmt.timeZone, now);
    const greeting =
        hour < 12
            ? t('ui.dashboard.greeting.morning', { name })
            : hour < 17
              ? t('ui.dashboard.greeting.afternoon', { name })
              : t('ui.dashboard.greeting.evening', { name });
    const canBook = can('bookings.manage');

    return (
        <section className="dash-hero">
            <div className="dash-hero-l">
                <div className="dash-hero-eyebrow">
                    <span className="dash-greeting">{greeting}</span>
                    <span className="dim dash-hero-sep">·</span>
                    <span className="dim">
                        {fmt.stayDate(hotelToday(fmt.timeZone, now), { weekday: 'long', day: 'numeric', month: 'long' })} ·{' '}
                        {fmt.dateTime(now.toISOString(), { hour: '2-digit', minute: '2-digit' })}
                    </span>
                </div>
                <h1>{hotel?.name ? t('ui.dashboard.heading', { hotel: hotel.name }) : t('ui.dashboard.title')}</h1>
                <p className="page-sub">{t('ui.dashboard.subtitle')}</p>
            </div>
            {today || canBook ? (
                <div className="dash-hero-r">
                    {today ? <FrontDeskCard counts={today.counts} checkOutTime={checkOutTime} /> : null}
                    {canBook ? (
                        <Button href="/admin/bookings/create">
                            <CalendarPlus size={15} strokeWidth={1.8} /> {t('ui.bookings.new')}
                        </Button>
                    ) : null}
                </div>
            ) : null}
        </section>
    );
}

/** The day's numbers, after the template's stat cards: a count, chips that break it down and a link to the full list. */
function Kpis({ today }) {
    const t = useT();
    const fmt = useFormat();
    const can = useCan();
    const { counts, occupancy } = today;
    const bold = (value) => <b>{fmt.number(value)}</b>;
    const tiles = [
        {
            key: 'arrivals',
            label: t('ui.dashboard.kpi.arrivals'),
            value: counts.arrivals,
            chips: [
                { key: 'done', text: t.rich('ui.dashboard.kpi.arrivals_meta', { count: bold(counts.arrivals_done) }) },
                { key: 'left', text: t.rich('ui.dashboard.kpi.arrivals_left', { count: bold(counts.arrivals - counts.arrivals_done) }) },
            ],
            link: { href: '/admin/bookings', label: t('ui.dashboard.kpi.links.arrivals') },
        },
        {
            key: 'departures',
            label: t('ui.dashboard.kpi.departures'),
            value: counts.departures,
            chips: [
                { key: 'done', text: t.rich('ui.dashboard.kpi.departures_meta', { count: bold(counts.departures_done) }) },
                { key: 'left', text: t.rich('ui.dashboard.kpi.departures_left', { count: bold(counts.departures - counts.departures_done) }) },
            ],
            link: { href: '/admin/room-chart', label: t('ui.dashboard.kpi.links.departures') },
        },
        {
            key: 'in_house',
            label: t('ui.dashboard.kpi.in_house'),
            value: counts.in_house,
            chips: [{ key: 'guests', text: t.rich('ui.dashboard.kpi.in_house_meta', { count: bold(counts.in_house_guests) }, counts.in_house_guests) }],
            link: { href: '/admin/bookings?period=in_house', label: t('ui.dashboard.kpi.links.in_house') },
        },
        {
            key: 'free',
            label: t('ui.dashboard.kpi.free'),
            value: occupancy.free,
            chips: [
                { key: 'sold', text: t.rich('ui.dashboard.kpi.free_sold', { count: bold(occupancy.sold) }) },
                { key: 'blocked', text: t.rich('ui.dashboard.kpi.free_meta', { count: bold(occupancy.blocked) }), warn: occupancy.blocked > 0 },
            ],
            link: can('calendar.view') ? { href: '/admin/calendar', label: t('ui.dashboard.kpi.links.free') } : null,
        },
    ];

    return (
        <section className="stat-row dash-kpi">
            {tiles.map((tile) => (
                <article key={tile.key} className="stat">
                    <div className="stat-label">{tile.label}</div>
                    <div className="stat-value">{fmt.number(tile.value)}</div>
                    <div className="stat-meta">
                        {tile.chips.map((chip) => (
                            <span key={chip.key} className={chip.warn ? 'kvchip kvchip-warn' : 'kvchip'}>
                                {chip.text}
                            </span>
                        ))}
                    </div>
                    {tile.link ? (
                        <Link href={tile.link.href} className="stat-foot">
                            <ChevronRight size={12} strokeWidth={2} /> {tile.link.label}
                        </Link>
                    ) : null}
                </article>
            ))}
        </section>
    );
}

/** Hotel setup as step tiles in the stat cards' style; the first step still to do is highlighted. */
function SetupCard({ setup, items }) {
    const t = useT();
    const fmt = useFormat();
    const status = {
        hotel: { done: setup.hotel_profile_complete, count: null },
        users: { done: setup.staff_count > 1, count: setup.staff_count },
        room_types: { done: setup.room_type_count > 0, count: setup.room_type_count },
        rooms: { done: setup.room_count > 0, count: setup.room_count },
        rate_plans: { done: setup.rate_plan_count > 0, count: setup.rate_plan_count },
        taxes: { done: setup.tax_count > 0, count: setup.tax_count },
    };
    const doneCount = items.filter((item) => status[item.key].done).length;
    const left = items.length - doneCount;
    const nextKey = items.find((item) => !status[item.key].done)?.key;
    const percent = percentOf(doneCount, items.length);

    return (
        <section className="card setup-card">
            <header className="card-head">
                <div className="card-head-l">
                    <span className="card-ico">
                        <ListChecks size={15} strokeWidth={1.8} />
                    </span>
                    <h2>{t('ui.dashboard.setup.title')}</h2>
                    <span className="count-pill">
                        {fmt.number(doneCount)}/{fmt.number(items.length)}
                    </span>
                </div>
                <div className="card-head-r">
                    <span className="dim">{t.choice('ui.dashboard.setup.left', left, { count: fmt.number(left) })}</span>
                </div>
            </header>
            <div className="setup-progress">
                <div
                    className="capacity-bar"
                    role="progressbar"
                    aria-valuemin={0}
                    aria-valuemax={items.length}
                    aria-valuenow={doneCount}
                    aria-label={t('ui.dashboard.setup.progress', { done: fmt.number(doneCount), total: fmt.number(items.length) })}
                >
                    <span style={{ width: `${percent}%` }} />
                </div>
                <span className="setup-progress-pct">{fmt.number(percent)}%</span>
            </div>
            <div className="setup-grid">
                {items.map((item) => {
                    const { done, count } = status[item.key];
                    const isNext = item.key === nextKey;
                    const text = count === null ? t(`ui.dashboard.setup.${item.key}.text`) : t.choice(`ui.dashboard.setup.${item.key}.text`, count, { count: fmt.number(count) });

                    return (
                        <Link key={item.key} href={item.href} className={`setup-step${done ? ' is-done' : ''}${isNext ? ' is-next' : ''}`}>
                            <span className="setup-step-ico">
                                <item.icon size={15} strokeWidth={1.8} />
                            </span>
                            <span className="setup-step-body">
                                <span className="setup-step-title">{t(`ui.dashboard.setup.${item.key}.title`)}</span>
                                <span className="setup-step-text" title={text}>
                                    {text}
                                </span>
                            </span>
                            {done ? (
                                <span className="cell-tag tag-green">
                                    <Check size={11} strokeWidth={2.4} /> {t('ui.dashboard.setup.done')}
                                </span>
                            ) : (
                                <span className={`cell-tag ${isNext ? 'tag-perm' : 'tag-amber'}`}>{isNext ? t('ui.dashboard.setup.next') : t('ui.dashboard.setup.todo')}</span>
                            )}
                        </Link>
                    );
                })}
            </div>
        </section>
    );
}

/** "Occupancy tonight", after the template's pulse card: rooms sold of the rooms that can be sold. */
function OccupancyCard({ today, date }) {
    const t = useT();
    const fmt = useFormat();
    const { occupancy, room_types: types } = today;
    const sellable = occupancy.capacity - occupancy.blocked;
    const minis = [
        { key: 'capacity', value: occupancy.capacity },
        { key: 'blocked', value: occupancy.blocked },
        { key: 'sold', value: occupancy.sold },
        { key: 'free', value: occupancy.free },
    ];

    return (
        <section className="card pulse-card" style={{ marginTop: 14 }}>
            <header className="card-head">
                <div className="card-head-l">
                    <h2>{t('ui.dashboard.occupancy.title')}</h2>
                    <span className="count-pill">{fmt.stayDate(date, { weekday: 'short', day: 'numeric', month: 'short' })}</span>
                </div>
            </header>
            <div className="pulse-body">
                <div className="pulse-l">
                    <div className="pulse-eyebrow">{t('ui.dashboard.occupancy.eyebrow')}</div>
                    <div className="pulse-big">
                        {fmt.number(percentOf(occupancy.sold, sellable))}
                        <span className="pulse-unit">%</span>
                    </div>
                    <div className="pulse-meta">
                        <span className="dim">{t('ui.dashboard.occupancy.sold_of', { sold: fmt.number(occupancy.sold), rooms: fmt.number(sellable) })}</span>
                    </div>
                    <div className="pulse-target">
                        <div className="pulse-target-bar" role="img" aria-label={t('ui.dashboard.occupancy.sold_of', { sold: fmt.number(occupancy.sold), rooms: fmt.number(sellable) })}>
                            <span className="is-sold" style={{ width: `${percentOf(occupancy.sold, occupancy.capacity)}%` }} />
                            <span className="is-blocked" style={{ width: `${percentOf(occupancy.blocked, occupancy.capacity)}%` }} />
                        </div>
                    </div>
                    <div className="pulse-strip">
                        {minis.map((mini) => (
                            <div key={mini.key} className="pulse-mini">
                                <div className="pulse-mini-label">{t(`ui.dashboard.occupancy.${mini.key}`)}</div>
                                <div className="pulse-mini-val">{fmt.number(mini.value)}</div>
                            </div>
                        ))}
                    </div>
                </div>
                <div className="pulse-r">
                    <div className="pulse-eyebrow">{t('ui.dashboard.occupancy.by_type')}</div>
                    {types.length === 0 ? (
                        <p className="form-note">{t('ui.dashboard.occupancy.no_rooms')}</p>
                    ) : (
                        <ul className="bar-list">
                            {types.map((type) => (
                                <li key={type.id}>
                                    <span className="bar-name" title={type.name}>
                                        {type.name}
                                    </span>
                                    <span className="bar-track">
                                        <span className="bar-fill" style={{ width: `${percentOf(type.booked, type.capacity)}%` }} />
                                        <span className="bar-fill-alt" style={{ width: `${percentOf(type.blocked, type.capacity)}%` }} />
                                    </span>
                                    <span className="bar-val">
                                        {fmt.number(type.booked)}/{fmt.number(type.capacity)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    <div className="bar-foot">
                        <span>
                            <span className="sw sw-g" /> {t('ui.dashboard.occupancy.sold')}
                        </span>
                        <span>
                            <span className="sw sw-b" /> {t('ui.dashboard.occupancy.blocked')}
                        </span>
                    </div>
                </div>
            </div>
        </section>
    );
}

function RoomChips({ rooms }) {
    return (
        <div className="chip-list">
            {rooms.map((room, index) => (
                <span key={index} className={`cell-tag ${room.number ? 'tag-blue' : 'tag-mute'}`}>
                    {room.number ? `${room.number} · ${room.type}` : room.type}
                </span>
            ))}
        </div>
    );
}

/** One of the day's lists (arrivals, departures, in-house) as a compact table. */
function BookingList({ title, icon: Icon, rows, empty, extra, action }) {
    const t = useT();

    return (
        <section className="card today-list">
            <header className="card-head">
                <div className="card-head-l">
                    <Icon size={16} strokeWidth={1.7} />
                    <h2>{title}</h2>
                    <span className="count-pill">{rows.length}</span>
                </div>
            </header>
            {rows.length === 0 ? (
                <div className="empty">
                    <Sparkles size={20} strokeWidth={1.6} />
                    <span>{empty}</span>
                </div>
            ) : (
                <div className="table-wrap">
                    <table className="data">
                        <thead>
                            <tr>
                                <th>{t('ui.bookings.fields.guest')}</th>
                                <th>{t('ui.bookings.fields.rooms')}</th>
                                <th>{extra.label}</th>
                                <th>{t('ui.bookings.fields.status')}</th>
                                <th className="th-actions" />
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <tr key={row.id}>
                                    <td>
                                        <Link href={`/admin/bookings/${row.id}`} className="id-cell">
                                            <span className="avatar">{initials(row.guest)}</span>
                                            <span className="id-cell-text">
                                                <span className="id-cell-name">{row.guest}</span>
                                                <span className="id-cell-sub mono">{row.number}</span>
                                            </span>
                                        </Link>
                                    </td>
                                    <td>
                                        <RoomChips rooms={row.rooms} />
                                    </td>
                                    <td>{extra.render(row)}</td>
                                    <td>
                                        <StatusBadge value={row.status} map="booking_status" />
                                    </td>
                                    <td>{action(row)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

/** Guests who still owe money (FR-5.1): in the house or checked out today, largest balance first. */
function UnpaidBalances({ rows }) {
    const t = useT();
    const fmt = useFormat();

    return (
        <section className="card today-list" style={{ marginTop: 14 }}>
            <header className="card-head">
                <div className="card-head-l">
                    <ReceiptText size={16} strokeWidth={1.7} />
                    <h2>{t('ui.dashboard.unpaid.title')}</h2>
                    <span className="count-pill">{rows.length}</span>
                </div>
            </header>
            {rows.length === 0 ? (
                <div className="empty">
                    <Sparkles size={20} strokeWidth={1.6} />
                    <span>{t('ui.dashboard.unpaid.empty')}</span>
                </div>
            ) : (
                <div className="table-wrap">
                    <table className="data">
                        <thead>
                            <tr>
                                <th>{t('ui.bookings.fields.guest')}</th>
                                <th>{t('ui.bookings.fields.status')}</th>
                                <th>{t('ui.bookings.fields.departure')}</th>
                                <th className="num">{t('ui.dashboard.unpaid.balance')}</th>
                                <th className="th-actions" />
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <tr key={row.id}>
                                    <td>
                                        <Link href={`/admin/bookings/${row.id}`} className="id-cell">
                                            <span className="avatar">{initials(row.guest)}</span>
                                            <span className="id-cell-text">
                                                <span className="id-cell-name">{row.guest}</span>
                                                <span className="id-cell-sub mono">{row.number}</span>
                                            </span>
                                        </Link>
                                    </td>
                                    <td>
                                        <StatusBadge value={row.status} map="booking_status" />
                                    </td>
                                    <td>{fmt.stayDate(row.departure, { weekday: 'short', day: 'numeric', month: 'short' })}</td>
                                    <td className="num">
                                        <b>{fmt.money(row.balance)}</b>
                                    </td>
                                    <td>
                                        <Button variant="ghost" className="today-act" href={`/admin/bookings/${row.id}/bill`}>
                                            <ReceiptText size={14} strokeWidth={1.8} /> {t('ui.dashboard.unpaid.open')}
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

function RoomsToClean({ rooms }) {
    const t = useT();
    const fmt = useFormat();
    const can = useCan();

    return (
        <section className="card">
            <header className="card-head">
                <div className="card-head-l">
                    <SprayCan size={16} strokeWidth={1.7} />
                    <h2>{t('ui.dashboard.clean.title')}</h2>
                    <span className="count-pill">{rooms.length}</span>
                </div>
            </header>
            {rooms.length === 0 ? (
                <div className="empty">
                    <Sparkles size={20} strokeWidth={1.6} />
                    <span>{t('ui.dashboard.clean.empty')}</span>
                </div>
            ) : (
                <ul className="doc-list" style={{ padding: '12px 16px' }}>
                    {rooms.map((room) => (
                        <li key={room.id}>
                            <div className="doc-icon">
                                <DoorOpen size={16} strokeWidth={1.6} />
                            </div>
                            <div style={{ flex: 1, minWidth: 0 }}>
                                <div className="doc-name">
                                    {t('ui.bookings.room_label', { number: room.number })} <span className="dim">· {room.type}</span>
                                </div>
                                <div className="doc-sub">{room.since ? t('ui.dashboard.clean.since', { date: fmt.dateTime(room.since) }) : t('enums.room_status.dirty')}</div>
                            </div>
                            <div className="doc-state chip-list">
                                {room.arrival_today ? <span className="cell-tag tag-amber">{t('ui.dashboard.clean.arrival_today')}</span> : null}
                                {room.occupied ? <span className="cell-tag tag-mute">{t('ui.dashboard.clean.occupied')}</span> : null}
                            </div>
                            {can('housekeeping.update_room_status') ? (
                                <Button variant="ghost" onClick={() => router.patch(`/admin/rooms/${room.id}/housekeeping`, { status: 'clean' }, { preserveScroll: true })}>
                                    <Sparkles size={14} strokeWidth={1.8} /> {t('ui.dashboard.clean.mark_clean')}
                                </Button>
                            ) : null}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function ActivityFeed({ entries }) {
    const t = useT();
    const fmt = useFormat();

    return (
        <section className="card">
            <header className="card-head">
                <div className="card-head-l">
                    <h2>{t('ui.dashboard.activity')}</h2>
                </div>
            </header>
            {entries.length === 0 ? (
                <div className="empty">
                    <Sparkles size={20} strokeWidth={1.6} />
                    <span>{t('ui.dashboard.no_activity')}</span>
                </div>
            ) : (
                <ul className="feed">
                    {entries.map((entry) => (
                        <li key={entry.id}>
                            <span className="feed-dot" style={{ background: entry.event === 'booking.cancelled' ? 'var(--rose)' : 'var(--g-600)' }} />
                            <div className="feed-l">
                                <div className="feed-t">
                                    {entry.label} ·{' '}
                                    <Link href={`/admin/bookings/${entry.booking_id}`} className="mono">
                                        {entry.number}
                                    </Link>
                                </div>
                                <div className="feed-s">{entry.user ?? t('ui.bookings.channel')}</div>
                            </div>
                            <div className="feed-r dim">{fmt.dateTime(entry.created_at, { hour: '2-digit', minute: '2-digit', day: 'numeric', month: 'short' })}</div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/**
 * Today (FR-5.1), after the template's dashboard: a greeting header with today's front-desk
 * progress, stat cards, the hotel setup steps (for admins until setup is complete), "Occupancy
 * tonight", the day's arrivals, departures and in-house guests, rooms to clean and recent
 * booking activity.
 */
export default function Dashboard({ today, checkOutTime, unpaid, roomsToClean, activity, setup }) {
    const t = useT();
    const fmt = useFormat();
    const can = useCan();
    const date = today?.date ?? fmt.today();
    const setupItems = SETUP_ITEMS.filter((item) => can(item.permission));
    const setupDone =
        setup.hotel_profile_complete && setup.staff_count > 1 && setup.room_type_count > 0 && setup.room_count > 0 && setup.rate_plan_count > 0 && setup.tax_count > 0;
    const frontDesk = can('front_desk.check_in_out');

    return (
        <>
            <Head title={t('ui.dashboard.title')} />
            <DashboardHero today={today} checkOutTime={checkOutTime} />

            {today ? <Kpis today={today} /> : null}

            {setupItems.length > 0 && !setupDone ? <SetupCard setup={setup} items={setupItems} /> : null}

            {today ? (
                <>
                    <OccupancyCard today={today} date={date} />
                    <div className="today-grid">
                        <BookingList
                            title={t('ui.dashboard.arrivals')}
                            icon={LogIn}
                            rows={today.arrivals}
                            empty={t('ui.dashboard.no_arrivals')}
                            extra={{ label: t('ui.dashboard.expected'), render: (row) => row.arrival_time ?? '—' }}
                            action={(row) =>
                                row.status === 'confirmed' && frontDesk ? (
                                    <Button variant="ghost" className="today-act" href={`/admin/bookings/${row.id}/check-in`}>
                                        <LogIn size={14} strokeWidth={1.8} /> {t('ui.stays.check_in')}
                                    </Button>
                                ) : null
                            }
                        />
                        <BookingList
                            title={t('ui.dashboard.departures')}
                            icon={LogOut}
                            rows={today.departures}
                            empty={t('ui.dashboard.no_departures')}
                            extra={{ label: t('ui.dashboard.arrived'), render: (row) => fmt.stayDate(row.arrival, { weekday: 'short', day: 'numeric', month: 'short' }) }}
                            action={(row) =>
                                row.status === 'checked_in' && frontDesk ? (
                                    <Button variant="ghost" className="today-act" href={`/admin/bookings/${row.id}`}>
                                        <LogOut size={14} strokeWidth={1.8} /> {t('ui.stays.check_out')}
                                    </Button>
                                ) : null
                            }
                        />
                    </div>
                    <div style={{ marginTop: 14 }}>
                        <BookingList
                            title={t('ui.dashboard.in_house')}
                            icon={UserRound}
                            rows={today.in_house}
                            empty={t('ui.dashboard.no_in_house')}
                            extra={{ label: t('ui.bookings.fields.departure'), render: (row) => fmt.stayDate(row.departure, { weekday: 'short', day: 'numeric', month: 'short' }) }}
                            action={() => null}
                        />
                    </div>
                    {unpaid ? <UnpaidBalances rows={unpaid} /> : null}
                </>
            ) : null}

            {roomsToClean || activity ? (
                <div className="today-grid">
                    {roomsToClean ? <RoomsToClean rooms={roomsToClean} /> : null}
                    {activity ? <ActivityFeed entries={activity} /> : null}
                </div>
            ) : null}

            {!today && !roomsToClean && (setupItems.length === 0 || setupDone) ? (
                <section className="card">
                    <div className="empty">
                        <Sparkles size={20} strokeWidth={1.6} />
                        <span>{t('ui.dashboard.nothing')}</span>
                    </div>
                </section>
            ) : null}
        </>
    );
}

Dashboard.layout = (page) => <AdminLayout>{page}</AdminLayout>;
