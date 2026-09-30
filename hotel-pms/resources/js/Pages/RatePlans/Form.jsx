import { Link } from '@inertiajs/react';
import { Field } from '../../Components/Field';
import FormSection from '../../Components/FormSection';
import { MoneyField, NumberField, RadioListField, SelectField, SwitchField, TextField } from '../../Components/FormFields';
import StatusBadge from '../../Components/StatusBadge';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

/** One row per number of adults (1 … max), keeping any values already entered. */
export function occupancyRows(maxAdults, existing = []) {
    return Array.from({ length: Math.max(1, Number(maxAdults) || 1) }, (_, i) => {
        const adults = i + 1;
        const found = existing.find((row) => Number(row.adults) === adults);

        return { adults, adjust_type: found?.adjust_type ?? '', adjust_value: found?.adjust_value ?? '' };
    });
}

/** "−10 %" / "+5,000.00" for an adjustment; values stay strings (no float maths). */
export function adjustmentLabel(fmt, type, value, currency) {
    if (!type || value === null || value === undefined || value === '') {
        return null;
    }

    const negative = String(value).startsWith('-');
    const magnitude = String(value).replace(/^[-+]/, '');
    const sign = negative ? '−' : '+';

    return type === 'percent' ? `${sign}${fmt.decimal(magnitude)} %` : `${sign}${fmt.money(magnitude, currency)}`;
}

/** Rate plan fields (FR-2.4–2.9), shared by Create and Edit. */
export default function RatePlanForm({ data, setData, errors, options, plan = null, seasonPrices = [], footer = null }) {
    const t = useT();
    const fmt = useFormat();
    const props = { data, setData, errors };
    const { currency, roomTypes, parentPlans, cancellationPolicies, mealPlanOptions, pricingModeOptions, adjustmentTypeOptions } = options;

    const roomType = plan ? { value: String(plan.room_type_id), max_adults: plan.room_type.max_adults } : roomTypes.find((type) => type.value === String(data.room_type_id));
    const maxAdults = roomType?.max_adults ?? 1;
    const parents = parentPlans.filter((parent) => parent.room_type_id === String(data.room_type_id));
    const canDerive = parents.length > 0 && !plan?.has_derived;
    const derived = data.price_source === 'derived';
    const perOccupancy = !derived && data.pricing_mode === 'per_occupancy';

    const changeRoomType = (value) => {
        const type = roomTypes.find((option) => option.value === value);
        setData((current) => ({
            ...current,
            room_type_id: value,
            parent_rate_plan_id: '',
            price_source: 'own',
            primary_adults: String(type?.max_adults ?? ''),
            occupancy_options: occupancyRows(type?.max_adults ?? 1, current.occupancy_options),
        }));
    };

    const setOption = (index, key, value) =>
        setData(
            'occupancy_options',
            data.occupancy_options.map((row, i) => (i === index ? { ...row, [key]: key === 'adjust_value' ? value.replace(/[^0-9.-]/g, '') : value } : row)),
        );

    const parentLabel = parents.find((parent) => parent.value === String(data.parent_rate_plan_id))?.label;

    return (
        <div className="form-grid">
            <section className="card form-card">
                <FormSection num="01" title={t('ui.rate_plans.sections.details.title')} description={t('ui.rate_plans.sections.details.description')}>
                    {plan ? (
                        <Field label={t('ui.rate_plans.fields.room_type')} hint={t('ui.rate_plans.hints.room_type_fixed')}>
                            {(id) => <input id={id} value={`${plan.room_type.name} (${plan.room_type.code})`} disabled />}
                        </Field>
                    ) : (
                        <Field label={t('ui.rate_plans.fields.room_type')} error={errors.room_type_id} hint={t('ui.rate_plans.hints.room_type')} required>
                            {(id, aria) => (
                                <select id={id} value={data.room_type_id ?? ''} onChange={(e) => changeRoomType(e.target.value)} {...aria}>
                                    <option value="">{t('ui.rate_plans.placeholders.room_type')}</option>
                                    {roomTypes.map((type) => (
                                        <option key={type.value} value={type.value}>
                                            {type.label}
                                        </option>
                                    ))}
                                </select>
                            )}
                        </Field>
                    )}
                    <SelectField name="meal_plan" label={t('ui.rate_plans.fields.meal_plan')} options={mealPlanOptions} required {...props} />
                    <TextField name="name" label={t('ui.rate_plans.fields.name')} placeholder={t('ui.rate_plans.placeholders.name')} maxLength={100} required {...props} />
                    <TextField
                        name="code"
                        label={t('ui.rate_plans.fields.code')}
                        placeholder={t('ui.rate_plans.placeholders.code')}
                        hint={t('ui.rate_plans.hints.code')}
                        maxLength={10}
                        required
                        style={{ fontFamily: 'var(--f-mono)' }}
                        {...props}
                        setData={(name, value) => setData(name, value.toUpperCase())}
                    />
                    <SelectField
                        name="cancellation_policy_id"
                        label={t('ui.rate_plans.fields.cancellation_policy')}
                        options={cancellationPolicies}
                        placeholder={t('ui.rate_plans.placeholders.no_policy')}
                        hint={cancellationPolicies.length === 0 ? t('ui.rate_plans.hints.no_policies') : undefined}
                        {...props}
                    />
                    <NumberField name="sort_order" label={t('ui.rate_plans.fields.sort_order')} min={0} max={999} {...props} />
                </FormSection>

                <FormSection num="02" title={t('ui.rate_plans.sections.price.title')} description={t('ui.rate_plans.sections.price.description')}>
                    <RadioListField
                        name="price_source"
                        label={t('ui.rate_plans.fields.price_source')}
                        options={[
                            { value: 'own', label: t('ui.rate_plans.price_source.own'), text: t('ui.rate_plans.price_source.own_text') },
                            ...(canDerive || derived ? [{ value: 'derived', label: t('ui.rate_plans.price_source.derived'), text: t('ui.rate_plans.price_source.derived_text') }] : []),
                        ]}
                        hint={plan?.has_derived ? t('ui.rate_plans.hints.has_derived') : undefined}
                        {...props}
                    />
                    {derived ? (
                        <>
                            <SelectField name="parent_rate_plan_id" label={t('ui.rate_plans.fields.parent')} options={parents} placeholder={t('ui.rate_plans.placeholders.parent')} required {...props} />
                            <SelectField name="derived_adjust_type" label={t('ui.rate_plans.fields.adjust_type')} options={adjustmentTypeOptions} required {...props} />
                            <TextField
                                name="derived_adjust_value"
                                label={t('ui.rate_plans.fields.adjust_value')}
                                hint={t('ui.rate_plans.hints.adjust_value')}
                                inputMode="decimal"
                                required
                                {...props}
                                setData={(name, value) => setData(name, value.replace(/[^0-9.-]/g, ''))}
                            />
                            <SwitchField name="inherits_restrictions" label={t('ui.rate_plans.fields.inherits_restrictions')} hint={t('ui.rate_plans.hints.inherits_restrictions')} {...props} />
                        </>
                    ) : (
                        <>
                            <MoneyField name="base_price" label={t('ui.rate_plans.fields.base_price')} hint={t('ui.rate_plans.hints.base_price')} currency={currency} required {...props} />
                            <MoneyField name="weekend_price" label={t('ui.rate_plans.fields.weekend_price')} hint={t('ui.rate_plans.hints.weekend_price')} currency={currency} {...props} />
                            <RadioListField
                                name="pricing_mode"
                                label={t('ui.rate_plans.fields.pricing_mode')}
                                options={pricingModeOptions.map((option) => ({ ...option, text: t(`ui.rate_plans.pricing_mode.${option.value}`) }))}
                                {...props}
                            />
                        </>
                    )}
                </FormSection>

                {perOccupancy ? (
                    <FormSection num="03" title={t('ui.rate_plans.sections.occupancy.title')} description={t('ui.rate_plans.sections.occupancy.description')}>
                        <div className="field field-full">
                            <table className="sub-table">
                                <thead>
                                    <tr>
                                        <th>{t('ui.rate_plans.fields.adults')}</th>
                                        <th>{t('ui.rate_plans.fields.primary')}</th>
                                        <th>{t('ui.rate_plans.fields.adjust_type')}</th>
                                        <th className="num">{t('ui.rate_plans.fields.adjust_value')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.occupancy_options.map((row, index) => {
                                        const primary = String(row.adults) === String(data.primary_adults);

                                        return (
                                            <tr key={row.adults}>
                                                <td>{t.choice('ui.rate_plans.adults_count', row.adults, { count: row.adults })}</td>
                                                <td>
                                                    <input
                                                        type="radio"
                                                        name="primary_adults"
                                                        checked={primary}
                                                        onChange={() => setData('primary_adults', String(row.adults))}
                                                        aria-label={t('ui.rate_plans.fields.primary')}
                                                    />
                                                </td>
                                                <td>
                                                    {primary ? (
                                                        <span className="form-note">{t('ui.rate_plans.main_price')}</span>
                                                    ) : (
                                                        <select value={row.adjust_type ?? ''} onChange={(e) => setOption(index, 'adjust_type', e.target.value)} aria-label={t('ui.rate_plans.fields.adjust_type')}>
                                                            <option value="">{t('ui.rate_plans.same_price')}</option>
                                                            {adjustmentTypeOptions.map((option) => (
                                                                <option key={option.value} value={option.value}>
                                                                    {option.label}
                                                                </option>
                                                            ))}
                                                        </select>
                                                    )}
                                                </td>
                                                <td>
                                                    {primary || !row.adjust_type ? null : (
                                                        <input
                                                            className="num"
                                                            inputMode="decimal"
                                                            value={row.adjust_value ?? ''}
                                                            onChange={(e) => setOption(index, 'adjust_value', e.target.value)}
                                                            aria-label={t('ui.rate_plans.fields.adjust_value')}
                                                        />
                                                    )}
                                                    {errors[`occupancy_options.${index}.adjust_value`] ? <div className="field-error">{errors[`occupancy_options.${index}.adjust_value`]}</div> : null}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                            {errors.primary_adults || errors.occupancy_options ? <div className="field-error">{errors.primary_adults ?? errors.occupancy_options}</div> : null}
                            <p className="form-note">{t('ui.rate_plans.hints.occupancy', { max: maxAdults })}</p>
                        </div>
                    </FormSection>
                ) : null}

                <FormSection num={perOccupancy ? '04' : '03'} title={t('ui.rate_plans.sections.restrictions.title')} description={t('ui.rate_plans.sections.restrictions.description')}>
                    <NumberField name="default_min_stay" label={t('ui.rate_plans.fields.default_min_stay')} min={1} max={365} required {...props} />
                    <NumberField name="default_max_stay" label={t('ui.rate_plans.fields.default_max_stay')} hint={t('ui.rate_plans.hints.max_stay')} min={1} max={365} {...props} />
                    <SwitchField name="default_closed_to_arrival" label={t('ui.rate_plans.fields.default_closed_to_arrival')} full={false} {...props} />
                    <SwitchField name="default_closed_to_departure" label={t('ui.rate_plans.fields.default_closed_to_departure')} full={false} {...props} />
                    <SwitchField name="default_stop_sell" label={t('ui.rate_plans.fields.default_stop_sell')} hint={t('ui.rate_plans.hints.stop_sell')} full={false} {...props} />
                </FormSection>

                <FormSection num={perOccupancy ? '05' : '04'} title={t('ui.rate_plans.sections.sale.title')} description={t('ui.rate_plans.sections.sale.description')}>
                    <SwitchField name="sell_on_channels" label={t('ui.rate_plans.fields.sell_on_channels')} hint={t('ui.rate_plans.hints.sell_on_channels')} full={false} {...props} />
                    <SwitchField name="is_active" label={t('ui.rate_plans.fields.is_active')} hint={t('ui.rate_plans.hints.is_active')} badge full={false} {...props} />
                </FormSection>
                {footer}
            </section>

            <aside className="form-aside">
                <div className="card preview-card">
                    <div className="preview-eyebrow">{t('ui.rate_plans.preview.eyebrow')}</div>
                    <div className="preview-name">{data.name || t('ui.rate_plans.preview.unnamed')}</div>
                    <div className="preview-code">{data.code || t('ui.rate_plans.preview.no_code')}</div>
                    <div className="preview-divider" />
                    <div className="preview-row">
                        <span>{t('ui.rate_plans.fields.meal_plan')}</span>
                        <b>{mealPlanOptions.find((option) => option.value === data.meal_plan)?.label ?? '—'}</b>
                    </div>
                    <div className="preview-row">
                        <span>{t('ui.rate_plans.fields.price')}</span>
                        <b>
                            {derived
                                ? `${parentLabel ?? '—'} ${adjustmentLabel(fmt, data.derived_adjust_type, data.derived_adjust_value, currency) ?? ''}`
                                : data.base_price
                                  ? fmt.money(data.base_price, currency)
                                  : '—'}
                        </b>
                    </div>
                    {!derived && data.weekend_price ? (
                        <div className="preview-row">
                            <span>{t('ui.rate_plans.fields.weekend_price')}</span>
                            <b>{fmt.money(data.weekend_price, currency)}</b>
                        </div>
                    ) : null}
                    <div className="preview-row">
                        <span>{t('ui.rate_plans.fields.status')}</span>
                        <b>
                            <StatusBadge value={Boolean(data.is_active)} map="active" />
                        </b>
                    </div>
                    {seasonPrices.length > 0 ? (
                        <>
                            <div className="preview-divider" />
                            <div className="preview-eyebrow">{t('ui.rate_plans.preview.seasons')}</div>
                            {seasonPrices.map((season) => (
                                <div key={season.season} className="preview-row">
                                    <span>
                                        {season.season}
                                        <br />
                                        <small className="form-note">
                                            {fmt.stayDate(season.first_night)} – {fmt.stayDate(season.last_night)}
                                        </small>
                                    </span>
                                    <b>{fmt.money(season.price, currency)}</b>
                                </div>
                            ))}
                        </>
                    ) : null}
                    <div className="preview-foot">
                        {t('ui.rate_plans.preview.foot')} <Link href="/admin/seasons">{t('ui.nav.seasons')}</Link>
                    </div>
                </div>
            </aside>
        </div>
    );
}
