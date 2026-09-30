import { useEffect, useState } from 'react';
import Button from '../../Components/Button';
import { Field } from '../../Components/Field';
import Modal from '../../Components/Modal';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

const BOOLEAN_FIELDS = ['closed_to_arrival', 'closed_to_departure', 'stop_sell'];

/**
 * Edit one rate plan on one night (FR-3.3). Nothing is saved here: changes are staged in the
 * calendar and saved together. A field can also go back to the plan's normal rules (null).
 *
 * `cell`: { plan, date, values: {price, min_stay, …}, overridden: [fields] }
 */
export default function CellEditor({ cell, staged, currency, onApply, onClose }) {
    const t = useT();
    const fmt = useFormat();
    const [draft, setDraft] = useState({});

    useEffect(() => {
        if (cell) {
            const initial = {};

            ['price', 'min_stay', 'max_stay', ...BOOLEAN_FIELDS].forEach((field) => {
                const value = field in staged ? staged[field] : cell.values[field];
                initial[field] = value === null || value === undefined ? '' : String(value);
            });

            setDraft(initial);
        }
    }, [cell]);

    if (!cell) {
        return null;
    }

    const { plan, date } = cell;
    const set = (field, value) => setDraft((current) => ({ ...current, [field]: value }));

    // A field changes when its draft differs from the value shown in the grid (staged or saved).
    const apply = () => {
        const changes = {};

        Object.entries(draft).forEach(([field, value]) => {
            if (field === 'price' && plan.is_derived) {
                return;
            }

            const shown = field in staged ? staged[field] : cell.values[field];
            const shownText = shown === null || shown === undefined ? '' : String(shown);

            if (value !== shownText) {
                changes[field] = value === '' ? null : BOOLEAN_FIELDS.includes(field) ? value === 'true' : value;
            }
        });

        onApply(changes);
    };

    const resetButton = (field) =>
        cell.overridden.includes(field) || (field in staged && staged[field] !== null) ? (
            <button type="button" className="link-btn" onClick={() => onApply({ [field]: null }, true)}>
                {t('ui.calendar.editor.reset')}
            </button>
        ) : null;

    return (
        <Modal
            open
            onClose={onClose}
            title={`${plan.name} · ${fmt.stayDate(date)}`}
            description={plan.is_derived ? t('ui.calendar.editor.derived') : t('ui.calendar.editor.help')}
            footer={
                <>
                    <Button variant="ghost" onClick={onClose}>
                        {t('ui.actions.cancel')}
                    </Button>
                    <Button onClick={apply}>{t('ui.calendar.editor.apply')}</Button>
                </>
            }
        >
            <div className="form-grid-2">
                <Field label={t('ui.calendar.editor.price', { currency })} hint={resetButton('price')}>
                    {(id, aria) => (
                        <input
                            id={id}
                            inputMode="decimal"
                            disabled={plan.is_derived}
                            value={draft.price ?? ''}
                            onChange={(e) => set('price', e.target.value.replace(/[^0-9.]/g, ''))}
                            {...aria}
                        />
                    )}
                </Field>
                <Field label={t('ui.calendar.editor.price_with_tax')}>{(id) => <input id={id} disabled value={fmt.money(cell.values.price_with_tax, currency)} />}</Field>
                <Field label={t('enums.rate_field.min_stay')} hint={resetButton('min_stay')}>
                    {(id, aria) => <input id={id} type="number" min={1} max={365} value={draft.min_stay ?? ''} onChange={(e) => set('min_stay', e.target.value)} {...aria} />}
                </Field>
                <Field label={t('enums.rate_field.max_stay')} hint={resetButton('max_stay') ?? t('ui.calendar.editor.no_max')}>
                    {(id, aria) => <input id={id} type="number" min={1} max={365} value={draft.max_stay ?? ''} onChange={(e) => set('max_stay', e.target.value)} {...aria} />}
                </Field>
                {BOOLEAN_FIELDS.map((field) => (
                    <Field key={field} label={t(`enums.rate_field.${field}`)} hint={resetButton(field)}>
                        {(id, aria) => (
                            <select id={id} value={draft[field] ?? 'false'} onChange={(e) => set(field, e.target.value)} {...aria}>
                                <option value="false">{t('ui.calendar.editor.no')}</option>
                                <option value="true">{t('ui.calendar.editor.yes')}</option>
                            </select>
                        )}
                    </Field>
                ))}
            </div>
        </Modal>
    );
}
