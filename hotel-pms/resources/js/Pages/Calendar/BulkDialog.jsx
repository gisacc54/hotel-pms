import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import { Field } from '../../Components/Field';
import Modal from '../../Components/Modal';
import { useT } from '../../lib/i18n';

const OPERATIONS = {
    price: ['set', 'increase_percent', 'decrease_percent', 'increase_amount', 'decrease_amount', 'clear'],
    min_stay: ['set', 'clear'],
    max_stay: ['set', 'clear'],
    closed_to_arrival: ['set', 'clear'],
    closed_to_departure: ['set', 'clear'],
    stop_sell: ['set', 'clear'],
};

const BOOLEAN_FIELDS = ['closed_to_arrival', 'closed_to_departure', 'stop_sell'];

const newLine = () => ({ rate_plan_ids: [], field: 'price', operation: 'increase_percent', value: '' });

/**
 * Bulk update (FR-3.4): a range of nights, the weekdays it applies to, and one or more lines,
 * each changing one value for some rate plans — e.g. all Fridays and Saturdays in December
 * +20 %. Saved at once: one change, one log entry per plan, one Channex update later.
 */
export default function BulkDialog({ open, onClose, types, range, fieldOptions, operationOptions, currency }) {
    const t = useT();
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        from: range.from,
        to: range.to,
        weekdays: [1, 2, 3, 4, 5, 6, 7],
        lines: [newLine()],
    });

    const close = () => {
        reset();
        clearErrors();
        onClose();
    };

    const setLine = (index, changes) => setData('lines', data.lines.map((line, i) => (i === index ? { ...line, ...changes } : line)));
    const toggle = (list, value) => (list.includes(value) ? list.filter((v) => v !== value) : [...list, value]);

    const submit = () => {
        post('/admin/calendar/bulk', { preserveScroll: true, onSuccess: close });
    };

    return (
        <Modal
            open={open}
            onClose={close}
            wide
            title={t('ui.calendar.bulk.title')}
            description={t('ui.calendar.bulk.description')}
            footer={
                <>
                    <Button variant="ghost" onClick={close}>
                        {t('ui.actions.cancel')}
                    </Button>
                    <Button onClick={submit} disabled={processing}>
                        {t('ui.calendar.bulk.apply')}
                    </Button>
                </>
            }
        >
            <div className="form-grid-2">
                <Field label={t('ui.calendar.bulk.from')} error={errors.from} required>
                    {(id, aria) => <input id={id} type="date" min={range.today} max={range.last} value={data.from} onChange={(e) => setData('from', e.target.value)} {...aria} />}
                </Field>
                <Field label={t('ui.calendar.bulk.to')} error={errors.to} required>
                    {(id, aria) => <input id={id} type="date" min={data.from || range.today} max={range.last} value={data.to} onChange={(e) => setData('to', e.target.value)} {...aria} />}
                </Field>
            </div>
            <Field label={t('ui.calendar.bulk.weekdays')} error={errors.weekdays} full>
                {() => (
                    <div className="chip-list">
                        {[1, 2, 3, 4, 5, 6, 7].map((day) => (
                            <button
                                key={day}
                                type="button"
                                className={`chip-toggle${data.weekdays.includes(day) ? ' is-on' : ''}`}
                                aria-pressed={data.weekdays.includes(day)}
                                onClick={() => setData('weekdays', toggle(data.weekdays, day))}
                            >
                                {t(`ui.weekdays.${day}`)}
                            </button>
                        ))}
                    </div>
                )}
            </Field>

            {data.lines.map((line, index) => {
                const isBoolean = BOOLEAN_FIELDS.includes(line.field);
                const operations = operationOptions.filter((option) => OPERATIONS[line.field].includes(option.value));
                const needsValue = line.operation !== 'clear';
                const priceOnly = line.field === 'price';

                return (
                    <fieldset key={index} className="bulk-line">
                        <legend>
                            {t('ui.calendar.bulk.line', { number: index + 1 })}
                            {data.lines.length > 1 ? (
                                <button type="button" className="link-btn" onClick={() => setData('lines', data.lines.filter((_, i) => i !== index))}>
                                    <Trash2 size={13} strokeWidth={1.8} /> {t('ui.calendar.bulk.remove_line')}
                                </button>
                            ) : null}
                        </legend>
                        <Field label={t('ui.calendar.bulk.plans')} error={errors[`lines.${index}.rate_plan_ids`] ?? errors[`lines.${index}.rate_plan_ids.0`]} full>
                            {() => (
                                <div className="room-picker">
                                    {types.map((type) => (
                                        <div key={type.id} className="room-picker-group">
                                            <span className="room-picker-head">
                                                {type.name} <span className="cell-tag tag-mute">{type.code}</span>
                                            </span>
                                            <div className="chip-list">
                                                {type.plans
                                                    .filter((plan) => !(priceOnly && plan.is_derived))
                                                    .map((plan) => {
                                                        const on = line.rate_plan_ids.includes(plan.id);

                                                        return (
                                                            <button
                                                                key={plan.id}
                                                                type="button"
                                                                className={`chip-toggle${on ? ' is-on' : ''}`}
                                                                aria-pressed={on}
                                                                onClick={() => setLine(index, { rate_plan_ids: toggle(line.rate_plan_ids, plan.id) })}
                                                            >
                                                                {plan.name}
                                                            </button>
                                                        );
                                                    })}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </Field>
                        <div className="form-grid-3">
                            <Field label={t('ui.calendar.bulk.field')} error={errors[`lines.${index}.field`]}>
                                {(id, aria) => (
                                    <select
                                        id={id}
                                        value={line.field}
                                        onChange={(e) =>
                                            setLine(index, {
                                                field: e.target.value,
                                                operation: 'set',
                                                value: BOOLEAN_FIELDS.includes(e.target.value) ? 'true' : '',
                                                rate_plan_ids: e.target.value === 'price' ? line.rate_plan_ids.filter((id) => !types.some((type) => type.plans.some((plan) => plan.id === id && plan.is_derived))) : line.rate_plan_ids,
                                            })
                                        }
                                        {...aria}
                                    >
                                        {fieldOptions.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                )}
                            </Field>
                            <Field label={t('ui.calendar.bulk.operation')} error={errors[`lines.${index}.operation`]}>
                                {(id, aria) => (
                                    <select id={id} value={line.operation} onChange={(e) => setLine(index, { operation: e.target.value })} {...aria}>
                                        {operations.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                )}
                            </Field>
                            {needsValue ? (
                                <Field label={line.operation.endsWith('percent') ? t('ui.calendar.bulk.percent') : priceOnly ? t('ui.calendar.bulk.amount', { currency }) : t('ui.calendar.bulk.value')} error={errors[`lines.${index}.value`]}>
                                    {(id, aria) =>
                                        isBoolean ? (
                                            <select id={id} value={line.value} onChange={(e) => setLine(index, { value: e.target.value })} {...aria}>
                                                <option value="true">{t('ui.calendar.editor.yes')}</option>
                                                <option value="false">{t('ui.calendar.editor.no')}</option>
                                            </select>
                                        ) : (
                                            <input id={id} inputMode="decimal" value={line.value} onChange={(e) => setLine(index, { value: e.target.value.replace(/[^0-9.]/g, '') })} {...aria} />
                                        )
                                    }
                                </Field>
                            ) : null}
                        </div>
                    </fieldset>
                );
            })}
            <Button variant="ghost" onClick={() => setData('lines', [...data.lines, newLine()])}>
                <Plus size={14} strokeWidth={1.8} /> {t('ui.calendar.bulk.add_line')}
            </Button>
            {errors.changes ? <p className="field-error-text">{errors.changes}</p> : null}
        </Modal>
    );
}
