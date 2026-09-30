import FormSection from '../../Components/FormSection';
import { MoneyField, NumberField, RadioListField, SwitchField, TextAreaField, TextField } from '../../Components/FormFields';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

/** "Free until 2 days before arrival, then the first night" — the policy in one line. */
export function policySummary(t, fmt, policy, currency) {
    const fee =
        policy.fee_type === 'percent'
            ? t('ui.cancellation_policies.summary.fee_percent', { percent: fmt.decimal(String(policy.fee_percent ?? '0').replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '')) })
            : policy.fee_type === 'fixed'
              ? t('ui.cancellation_policies.summary.fee_fixed', { amount: fmt.money(policy.fee_amount ?? '0', currency) })
              : t('ui.cancellation_policies.summary.fee_first_night');

    if (policy.free_until_days_before === null || policy.free_until_days_before === '' || policy.refundable === false) {
        return t('ui.cancellation_policies.summary.non_refundable', { fee });
    }

    return t.choice('ui.cancellation_policies.summary.refundable', Number(policy.free_until_days_before), { days: policy.free_until_days_before, fee });
}

/** Cancellation policy fields (FR-2.9), shared by Create and Edit. */
export default function CancellationPolicyForm({ data, setData, errors, feeTypeOptions, currency, footer = null }) {
    const t = useT();
    const fmt = useFormat();
    const props = { data, setData, errors };

    return (
        <div className="form-grid">
            <section className="card form-card">
                <FormSection num="01" title={t('ui.cancellation_policies.sections.details.title')} description={t('ui.cancellation_policies.sections.details.description')}>
                    <TextField name="name" label={t('ui.cancellation_policies.fields.name')} placeholder={t('ui.cancellation_policies.placeholders.name')} maxLength={100} required autoFocus {...props} />
                    <TextAreaField name="description" label={t('ui.cancellation_policies.fields.description')} hint={t('ui.cancellation_policies.hints.description')} {...props} />
                </FormSection>
                <FormSection num="02" title={t('ui.cancellation_policies.sections.rules.title')} description={t('ui.cancellation_policies.sections.rules.description')}>
                    <RadioListField
                        name="refundable"
                        label={t('ui.cancellation_policies.fields.refundable')}
                        options={[
                            { value: true, label: t('ui.cancellation_policies.refundable.yes'), text: t('ui.cancellation_policies.refundable.yes_text') },
                            { value: false, label: t('ui.cancellation_policies.refundable.no'), text: t('ui.cancellation_policies.refundable.no_text') },
                        ]}
                        {...props}
                    />
                    {data.refundable ? (
                        <NumberField name="free_until_days_before" label={t('ui.cancellation_policies.fields.free_until_days_before')} hint={t('ui.cancellation_policies.hints.days')} min={0} max={365} required {...props} />
                    ) : null}
                    <RadioListField name="fee_type" label={t('ui.cancellation_policies.fields.fee_type')} options={feeTypeOptions} {...props} />
                    {data.fee_type === 'percent' ? <NumberField name="fee_percent" label={t('ui.cancellation_policies.fields.fee_percent')} min={0} max={100} step="any" required {...props} /> : null}
                    {data.fee_type === 'fixed' ? <MoneyField name="fee_amount" label={t('ui.cancellation_policies.fields.fee_amount')} currency={currency} required {...props} /> : null}
                </FormSection>
                <FormSection num="03" title={t('ui.cancellation_policies.sections.display.title')} description={t('ui.cancellation_policies.sections.display.description')}>
                    <NumberField name="sort_order" label={t('ui.cancellation_policies.fields.sort_order')} min={0} max={999} {...props} />
                    <SwitchField name="is_active" label={t('ui.cancellation_policies.fields.is_active')} hint={t('ui.cancellation_policies.hints.is_active')} badge full={false} {...props} />
                </FormSection>
                {footer}
            </section>
            <aside className="form-aside">
                <div className="card preview-card">
                    <div className="preview-eyebrow">{t('ui.cancellation_policies.preview.eyebrow')}</div>
                    <div className="preview-name">{data.name || t('ui.cancellation_policies.preview.unnamed')}</div>
                    <div className="preview-divider" />
                    <p className="form-note">{policySummary(t, fmt, data, currency)}</p>
                    <div className="preview-foot">{t('ui.cancellation_policies.preview.foot')}</div>
                </div>
            </aside>
        </div>
    );
}
