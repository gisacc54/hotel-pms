import FormSection from '../../Components/FormSection';
import { DateField, SwitchField, TextField } from '../../Components/FormFields';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

const cleanMoney = (value) => value.replace(/[^0-9.]/g, '');

/** The form's `prices` rows: one per rate plan with its own prices, blank = normal prices. */
export function initialPrices(plans) {
    return plans.map((plan) => ({ rate_plan_id: plan.id, price: plan.price ?? '', weekend_price: plan.season_weekend_price ?? '' }));
}

/** Season fields (FR-2.5), shared by Create and Edit. */
export default function SeasonForm({ data, setData, errors, plans, currency, footer = null }) {
    const t = useT();
    const fmt = useFormat();
    const props = { data, setData, errors };
    const setPrice = (index, key, value) => setData('prices', data.prices.map((row, i) => (i === index ? { ...row, [key]: cleanMoney(value) } : row)));

    return (
        <section className="card form-card">
            <FormSection num="01" title={t('ui.seasons.sections.details.title')} description={t('ui.seasons.sections.details.description')}>
                <TextField name="name" label={t('ui.seasons.fields.name')} placeholder={t('ui.seasons.placeholders.name')} maxLength={100} required autoFocus {...props} />
                <SwitchField name="is_active" label={t('ui.seasons.fields.is_active')} hint={t('ui.seasons.hints.is_active')} badge full={false} {...props} />
                <DateField name="first_night" label={t('ui.seasons.fields.first_night')} required {...props} />
                <DateField name="last_night" label={t('ui.seasons.fields.last_night')} min={data.first_night || undefined} required {...props} />
            </FormSection>
            <FormSection num="02" title={t('ui.seasons.sections.prices.title')} description={t('ui.seasons.sections.prices.description')}>
                <div className="field field-full">
                    {plans.length === 0 ? (
                        <p className="form-note">{t('ui.seasons.no_plans')}</p>
                    ) : (
                        <table className="sub-table">
                            <thead>
                                <tr>
                                    <th>{t('ui.seasons.fields.rate_plan')}</th>
                                    <th className="num">{t('ui.seasons.fields.normal_price')}</th>
                                    <th className="num">{t('ui.seasons.fields.price', { currency })}</th>
                                    <th className="num">{t('ui.seasons.fields.weekend_price', { currency })}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {plans.map((plan, index) => (
                                    <tr key={plan.id}>
                                        <td>
                                            <b>{plan.name}</b> <span className="cell-tag tag-mute">{plan.room_type_code}</span>
                                            {plan.is_active ? null : <span className="cell-tag tag-mute">{t('enums.active.false')}</span>}
                                        </td>
                                        <td className="num">
                                            {fmt.money(plan.base_price, currency)}
                                            {plan.weekend_price ? <small className="form-note"> · {fmt.money(plan.weekend_price, currency)}</small> : null}
                                        </td>
                                        <td>
                                            <input
                                                className="num"
                                                inputMode="decimal"
                                                aria-label={t('ui.seasons.fields.price', { currency })}
                                                value={data.prices[index]?.price ?? ''}
                                                onChange={(e) => setPrice(index, 'price', e.target.value)}
                                            />
                                            {errors[`prices.${index}.price`] ? <div className="field-error">{errors[`prices.${index}.price`]}</div> : null}
                                        </td>
                                        <td>
                                            <input
                                                className="num"
                                                inputMode="decimal"
                                                aria-label={t('ui.seasons.fields.weekend_price', { currency })}
                                                value={data.prices[index]?.weekend_price ?? ''}
                                                onChange={(e) => setPrice(index, 'weekend_price', e.target.value)}
                                            />
                                            {errors[`prices.${index}.weekend_price`] ? <div className="field-error">{errors[`prices.${index}.weekend_price`]}</div> : null}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                    <p className="form-note">{t('ui.seasons.prices_hint')}</p>
                </div>
            </FormSection>
            {footer}
        </section>
    );
}
