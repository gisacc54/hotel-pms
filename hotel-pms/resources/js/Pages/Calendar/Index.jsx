import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight, Layers, Wrench } from 'lucide-react';
import { useMemo, useState } from 'react';
import Button from '../../Components/Button';
import Modal from '../../Components/Modal';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import BulkDialog from './BulkDialog';
import CellEditor from './CellEditor';

const cellKey = (planId, date) => `${planId}|${date}`;

/** "2026-12-04" + n days, in plain calendar arithmetic (no time zones involved). */
function addDays(date, days) {
    const [y, m, d] = date.split('-').map(Number);
    const next = new Date(Date.UTC(y, m - 1, d + days));

    return next.toISOString().slice(0, 10);
}

/** "150000.00" → "150,000"; keeps real cents ("99.50" → "99.50"). Strings only, never floats. */
function compact(fmt, value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return fmt.decimal(String(value).replace(/\.0+$/, ''));
}

/**
 * The availability and rates calendar (FR-3.1–3.6). Rows per room type: rooms available (always
 * calculated: rooms − blocks − bookings), then each rate plan's price, price with tax and
 * restrictions. Editors stage changes in the grid and save them together (FR-3.3); the bulk
 * dialog changes date ranges (FR-3.4). Receptionists and accountants see it read-only.
 */
export default function CalendarIndex({ grid, range, can, currency, fieldOptions, operationOptions }) {
    const t = useT();
    const fmt = useFormat();
    const [staged, setStaged] = useState({});
    const [editing, setEditing] = useState(null);
    const [availabilityCell, setAvailabilityCell] = useState(null);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [saving, setSaving] = useState(false);
    const [saveError, setSaveError] = useState(null);

    const stagedCount = useMemo(() => Object.values(staged).reduce((sum, fields) => sum + Object.keys(fields).length, 0), [staged]);

    const go = (from, days = range.days) => {
        router.get('/admin/calendar', { from, days }, { preserveState: true, preserveScroll: true, replace: true, only: ['grid', 'range'] });
    };

    const stage = (planId, date, changes) => {
        setSaveError(null);
        setStaged((current) => {
            const key = cellKey(planId, date);
            const fields = { ...(current[key] ?? {}), ...changes };

            return { ...current, [key]: fields };
        });
    };

    const discard = () => {
        setStaged({});
        setSaveError(null);
    };

    const save = () => {
        const changes = Object.entries(staged).flatMap(([key, fields]) => {
            const [planId, date] = key.split('|');

            return Object.entries(fields).map(([field, value]) => ({ rate_plan_id: Number(planId), date, field, value }));
        });

        setSaving(true);
        router.post(
            '/admin/calendar/changes',
            { changes },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setStaged({}),
                onError: (errors) => setSaveError(errors.changes ?? Object.values(errors)[0] ?? null),
                onFinish: () => setSaving(false),
            },
        );
    };

    const valueOf = (plan, index, field) => {
        const date = grid.dates[index].date;
        const fields = staged[cellKey(plan.id, date)];

        return fields && field in fields && fields[field] !== null ? fields[field] : plan[field][index];
    };

    const openEditor = (type, plan, index) => {
        if (!can.edit_rates) {
            return;
        }

        const date = grid.dates[index].date;
        setEditing({
            plan,
            date,
            values: {
                price: plan.price[index],
                price_with_tax: plan.price_with_tax[index],
                min_stay: plan.min_stay[index],
                max_stay: plan.max_stay[index],
                closed_to_arrival: plan.closed_to_arrival[index],
                closed_to_departure: plan.closed_to_departure[index],
                stop_sell: plan.stop_sell[index],
            },
            overridden: plan.overridden[index],
        });
    };

    const monthLabel = (date, index) => (index === 0 || date.endsWith('-01') ? fmt.stayDate(date, { month: 'short', year: 'numeric' }) : null);

    return (
        <>
            <Head title={t('ui.calendar.title')} />
            <PageHeader
                title={t('ui.calendar.title')}
                eyebrow={`${fmt.stayDate(range.from)} – ${fmt.stayDate(range.to)}`}
                subtitle={can.edit_rates ? t('ui.calendar.subtitle_edit') : t('ui.calendar.subtitle_view')}
                primaryAction={
                    <div className="chip-list">
                        {can.block_rooms ? (
                            <Button variant="ghost" href={`/admin/room-blocks/create?first_night=${range.from}`}>
                                <Wrench size={15} strokeWidth={1.8} /> {t('ui.calendar.block_rooms')}
                            </Button>
                        ) : null}
                        {can.edit_rates ? (
                            <Button onClick={() => setBulkOpen(true)}>
                                <Layers size={15} strokeWidth={1.8} /> {t('ui.calendar.bulk_update')}
                            </Button>
                        ) : null}
                    </div>
                }
            />

            <section className="card cal-card">
                <div className="cal-toolbar">
                    <div className="chip-list">
                        <Button variant="ghost" onClick={() => go(addDays(range.from, -30))} aria-label={t('ui.calendar.nav.back_month')} disabled={range.from <= range.today}>
                            <ChevronsLeft size={15} strokeWidth={1.8} />
                        </Button>
                        <Button variant="ghost" onClick={() => go(addDays(range.from, -7))} aria-label={t('ui.calendar.nav.back_week')} disabled={range.from <= range.today}>
                            <ChevronLeft size={15} strokeWidth={1.8} />
                        </Button>
                        <Button variant="ghost" onClick={() => go(range.today)}>
                            <CalendarDays size={15} strokeWidth={1.8} /> {t('ui.calendar.nav.today')}
                        </Button>
                        <Button variant="ghost" onClick={() => go(addDays(range.from, 7))} aria-label={t('ui.calendar.nav.forward_week')} disabled={range.to >= range.last}>
                            <ChevronRight size={15} strokeWidth={1.8} />
                        </Button>
                        <Button variant="ghost" onClick={() => go(addDays(range.from, 30))} aria-label={t('ui.calendar.nav.forward_month')} disabled={range.to >= range.last}>
                            <ChevronsRight size={15} strokeWidth={1.8} />
                        </Button>
                        <input
                            type="date"
                            className="cal-date"
                            aria-label={t('ui.calendar.nav.go_to')}
                            min={range.today}
                            max={range.last}
                            value={range.from}
                            onChange={(e) => e.target.value && go(e.target.value)}
                        />
                    </div>
                    <div className="chip-list" role="group" aria-label={t('ui.calendar.nav.window')}>
                        {range.sizes.map((size) => (
                            <button key={size} type="button" className={`chip-toggle${range.days === size ? ' is-on' : ''}`} aria-pressed={range.days === size} onClick={() => go(range.from, size)}>
                                {t('ui.calendar.nav.days', { count: size })}
                            </button>
                        ))}
                    </div>
                </div>

                {grid.types.length === 0 ? (
                    <p className="form-note cal-empty">
                        {t('ui.calendar.empty')} <Link href="/admin/room-types">{t('ui.nav.room_types')}</Link>
                    </p>
                ) : (
                    <div className="cal-scroll">
                        <table className="cal-grid">
                            <thead>
                                <tr>
                                    <th className="cal-corner" scope="col">
                                        {t('ui.calendar.corner', { currency })}
                                    </th>
                                    {grid.dates.map((day, index) => (
                                        <th
                                            key={day.date}
                                            scope="col"
                                            className={`cal-day${day.weekend ? ' is-weekend' : ''}${day.date === range.today ? ' is-today' : ''}`}
                                        >
                                            <span className="cal-month">{monthLabel(day.date, index)}</span>
                                            <span className="cal-dow">{fmt.stayDate(day.date, { weekday: 'short' })}</span>
                                            <span className="cal-dom">{fmt.stayDate(day.date, { day: 'numeric' })}</span>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            {grid.types.map((type) => (
                                <tbody key={type.id} className="cal-type">
                                    <tr className="cal-avail-row">
                                        <th scope="row" className="cal-label">
                                            <b>{type.name}</b> <span className="cell-tag tag-mute">{type.code}</span>
                                            <small>{t.choice('ui.calendar.rooms', type.capacity, { count: type.capacity })}</small>
                                        </th>
                                        {grid.dates.map((day, index) => {
                                            const available = type.available[index];
                                            const level = available <= 0 ? 'is-none' : available <= Math.max(1, Math.floor(type.capacity / 5)) ? 'is-low' : '';

                                            return (
                                                <td
                                                    key={day.date}
                                                    className={`cal-avail ${level}${day.weekend ? ' is-weekend' : ''}${can.edit_rates || can.block_rooms ? ' is-editable' : ''}`}
                                                    title={t('ui.calendar.availability_title', { available, blocked: type.blocked[index], booked: type.booked[index] })}
                                                    onClick={() => (can.edit_rates || can.block_rooms) && setAvailabilityCell({ type, date: day.date })}
                                                >
                                                    <b>{available}</b>
                                                    {type.blocked[index] > 0 ? <small>{t('ui.calendar.blocked_short', { count: type.blocked[index] })}</small> : null}
                                                </td>
                                            );
                                        })}
                                    </tr>
                                    {type.plans.map((plan) => (
                                        <tr key={plan.id} className="cal-plan-row">
                                            <th scope="row" className="cal-label cal-plan-label">
                                                {plan.name} <span className="cal-code">{plan.code}</span>
                                                {plan.is_derived ? <small>{t('ui.calendar.derived')}</small> : null}
                                            </th>
                                            {grid.dates.map((day, index) => {
                                                const key = cellKey(plan.id, day.date);
                                                const isStaged = Boolean(staged[key]);
                                                const stopSell = valueOf(plan, index, 'stop_sell');
                                                const minStay = valueOf(plan, index, 'min_stay');
                                                const price = valueOf(plan, index, 'price');
                                                const withTax = plan.price_with_tax[index];
                                                const overridden = plan.overridden[index].length > 0;

                                                return (
                                                    <td
                                                        key={day.date}
                                                        className={`cal-rate${stopSell ? ' is-closed' : ''}${isStaged ? ' is-staged' : ''}${day.weekend ? ' is-weekend' : ''}${can.edit_rates ? ' is-editable' : ''}`}
                                                        onClick={() => openEditor(type, plan, index)}
                                                    >
                                                        <span className="cal-price">{compact(fmt, price)}</span>
                                                        {!isStaged && withTax !== plan.price[index] ? <span className="cal-tax">{compact(fmt, withTax)}</span> : null}
                                                        <span className="cal-flags">
                                                            {overridden ? <i className="cal-dot" title={t('ui.calendar.overridden')} /> : null}
                                                            {Number(minStay) > 1 ? <em>{t('ui.calendar.min_stay_short', { count: minStay })}</em> : null}
                                                            {valueOf(plan, index, 'closed_to_arrival') ? <em>{t('ui.calendar.cta')}</em> : null}
                                                            {valueOf(plan, index, 'closed_to_departure') ? <em>{t('ui.calendar.ctd')}</em> : null}
                                                        </span>
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            ))}
                        </table>
                    </div>
                )}

                <div className="cal-legend">
                    <span>
                        <i className="cal-swatch is-weekend" /> {t('ui.calendar.legend.weekend')}
                    </span>
                    <span>
                        <i className="cal-swatch is-closed" /> {t('ui.calendar.legend.stop_sell')}
                    </span>
                    <span>
                        <i className="cal-dot" /> {t('ui.calendar.legend.overridden')}
                    </span>
                    <span className="cal-tax">{t('ui.calendar.legend.with_tax')}</span>
                </div>
            </section>

            {stagedCount > 0 ? (
                <div className="cal-savebar" role="status">
                    <span>{saveError ?? t.choice('ui.calendar.unsaved', stagedCount, { count: stagedCount })}</span>
                    <div className="chip-list">
                        <Button variant="ghost" onClick={discard} disabled={saving}>
                            {t('ui.calendar.discard')}
                        </Button>
                        <Button onClick={save} disabled={saving}>
                            {t('ui.calendar.save')}
                        </Button>
                    </div>
                </div>
            ) : null}

            <CellEditor
                cell={editing}
                staged={editing ? (staged[cellKey(editing.plan.id, editing.date)] ?? {}) : {}}
                currency={currency}
                onClose={() => setEditing(null)}
                onApply={(changes) => {
                    if (Object.keys(changes).length > 0) {
                        stage(editing.plan.id, editing.date, changes);
                    }

                    setEditing(null);
                }}
            />

            <Modal
                open={availabilityCell !== null}
                onClose={() => setAvailabilityCell(null)}
                title={availabilityCell ? `${availabilityCell.type.name} · ${fmt.stayDate(availabilityCell.date)}` : ''}
                description={t('ui.calendar.availability_help')}
                footer={
                    <Button variant="ghost" onClick={() => setAvailabilityCell(null)}>
                        {t('ui.actions.cancel')}
                    </Button>
                }
            >
                {availabilityCell ? (
                    <div className="radio-list">
                        {can.edit_rates && availabilityCell.type.plans.length > 0 ? (
                            <>
                                <Button
                                    variant="ghost"
                                    onClick={() => {
                                        availabilityCell.type.plans.forEach((plan) => stage(plan.id, availabilityCell.date, { stop_sell: true }));
                                        setAvailabilityCell(null);
                                    }}
                                >
                                    {t('ui.calendar.stop_sell_all')}
                                </Button>
                                <Button
                                    variant="ghost"
                                    onClick={() => {
                                        availabilityCell.type.plans.forEach((plan) => stage(plan.id, availabilityCell.date, { stop_sell: false }));
                                        setAvailabilityCell(null);
                                    }}
                                >
                                    {t('ui.calendar.open_all')}
                                </Button>
                            </>
                        ) : null}
                        {can.block_rooms ? (
                            <Button variant="ghost" href={`/admin/room-blocks/create?room_type_id=${availabilityCell.type.id}&first_night=${availabilityCell.date}`}>
                                <Wrench size={15} strokeWidth={1.8} /> {t('ui.calendar.block_rooms_of_type')}
                            </Button>
                        ) : null}
                    </div>
                ) : null}
            </Modal>

            {can.edit_rates ? (
                <BulkDialog
                    open={bulkOpen}
                    onClose={() => setBulkOpen(false)}
                    types={grid.types}
                    range={range}
                    fieldOptions={fieldOptions}
                    operationOptions={operationOptions}
                    currency={currency}
                />
            ) : null}
        </>
    );
}

CalendarIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
