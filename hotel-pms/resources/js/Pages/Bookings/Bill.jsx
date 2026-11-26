import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRightLeft,
    Ban,
    Download,
    FilePlus2,
    FileText,
    Mail,
    Pencil,
    Percent,
    Plus,
    Printer,
    ReceiptText,
    RotateCcw,
    SplitSquareHorizontal,
    Undo2,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import Button from '../../Components/Button';
import { Field } from '../../Components/Field';
import { DateField, MoneyField, NumberField, SelectField, SwitchField, TextAreaField, TextField } from '../../Components/FormFields';
import Modal from '../../Components/Modal';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import { isZero } from './RoomsEditor';

const isNegative = (amount) => typeof amount === 'string' && amount.trim().startsWith('-');
const withoutSign = (amount) => (isNegative(amount) ? amount.trim().slice(1) : amount);
const plainRate = (rate) => (rate ? String(rate).replace(/\.?0+$/, '') : rate);
// What the form field components take from an Inertia form (never the whole form: TextField
// passes unknown props on to its <input>).
const fieldsOf = (form) => ({ data: form.data, setData: form.setData, errors: form.errors });

/** A dialog bound to an Inertia form: Cancel and a submit button that posts to `url`. */
function FormDialog({ open, onClose, title, description, submitLabel, form, url, method = 'post', danger = false, wide = false, disabled = false, children }) {
    const t = useT();

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    const submit = () => (disabled ? null : form[method](url, { preserveScroll: true, onSuccess: close }));

    return (
        <Modal
            open={open}
            onClose={close}
            title={title}
            description={description}
            wide={wide}
            footer={
                <>
                    <Button variant="ghost" onClick={close}>
                        {t('ui.actions.cancel')}
                    </Button>
                    <Button variant={danger ? 'danger' : 'primary'} onClick={submit} disabled={form.processing || disabled}>
                        {submitLabel}
                    </Button>
                </>
            }
        >
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    submit();
                }}
            >
                {children}
            </form>
        </Modal>
    );
}

/** A correction that needs a reason (FR-7.9): reversing a payment, a charge or a payout, crediting an invoice. */
function ReasonDialog({ dialog, onClose }) {
    const t = useT();
    const form = useForm({ reason: '' });

    return (
        <FormDialog open onClose={onClose} title={dialog.title} description={dialog.description} submitLabel={dialog.confirm} form={form} url={dialog.url} danger>
            <TextAreaField name="reason" label={t('ui.billing.reason')} hint={t('ui.billing.reason_hint')} required maxLength={500} {...fieldsOf(form)} />
        </FormDialog>
    );
}

function billOptions(t, bills) {
    return bills.map((bill) => ({ value: String(bill.id), label: t('ui.billing.bill_option', { number: bill.position, name: bill.bill_to.name }) }));
}

function PaymentDialog({ booking, bills, folioId, options, can, onClose }) {
    const t = useT();
    const fmt = useFormat();
    const bill = bills.find((item) => item.id === folioId) ?? bills[0];
    const balance = bill.totals.balance;
    const form = useForm({
        folio_id: String(bill.id),
        payment_method_id: options.methods[0] ? String(options.methods[0].id) : '',
        currency: options.currency,
        amount: isNegative(balance) || isZero(balance) ? '' : balance,
        reference: '',
        is_vcc: false,
    });
    const currencies = [options.currency, options.second_currency].filter(Boolean);

    return (
        <FormDialog open onClose={onClose} title={t('ui.billing.payment.title')} description={t('ui.billing.payment.description', { number: booking.number })} submitLabel={t('ui.billing.payment.submit')} form={form} url={`/admin/bookings/${booking.id}/payments`} disabled={options.methods.length === 0}>
            <div className="form-grid-2">
                {bills.length > 1 ? <SelectField name="folio_id" label={t('ui.billing.bill')} options={billOptions(t, bills)} required {...fieldsOf(form)} /> : null}
                <SelectField name="payment_method_id" label={t('ui.billing.payment.method')} options={options.methods.map((method) => ({ value: String(method.id), label: method.name }))} required {...fieldsOf(form)} />
                {currencies.length > 1 ? <SelectField name="currency" label={t('ui.billing.payment.currency')} options={currencies.map((code) => ({ value: code, label: code }))} required {...fieldsOf(form)} /> : null}
                <MoneyField
                    name="amount"
                    label={t('ui.billing.payment.amount')}
                    currency={form.data.currency}
                    required
                    hint={
                        form.data.currency !== options.currency
                            ? t('ui.billing.payment.rate', { second: options.second_currency, rate: fmt.decimal(plainRate(options.exchange_rate)), main: options.currency })
                            : t('ui.billing.payment.balance_hint', { amount: fmt.money(balance, booking.currency) })
                    }
                    {...fieldsOf(form)}
                />
                <TextField name="reference" label={t('ui.billing.payment.reference')} hint={t('ui.billing.payment.reference_hint')} maxLength={100} {...fieldsOf(form)} />
            </div>
            {can.vcc ? <SwitchField name="is_vcc" label={t('ui.billing.payment.vcc')} hint={t('ui.billing.payment.vcc_hint')} {...fieldsOf(form)} /> : null}
            {options.methods.length === 0 ? <p className="form-note">{t('ui.billing.payment.no_methods')}</p> : null}
        </FormDialog>
    );
}

function RefundDialog({ payment, onClose }) {
    const t = useT();
    const fmt = useFormat();
    const form = useForm({ amount: payment.refundable ?? '', reason: '' });

    return (
        <FormDialog open onClose={onClose} title={t('ui.billing.refund.title', { number: payment.receipt_number })} description={t('ui.billing.refund.description')} submitLabel={t('ui.billing.refund.submit')} form={form} url={`/admin/payments/${payment.id}/refund`} danger>
            <MoneyField name="amount" label={t('ui.billing.payment.amount')} currency={payment.currency} required hint={t('ui.billing.refund.max', { amount: fmt.money(payment.refundable, payment.currency) })} {...fieldsOf(form)} />
            <TextAreaField name="reason" label={t('ui.billing.reason')} required maxLength={500} {...fieldsOf(form)} />
        </FormDialog>
    );
}

function ExtraDialog({ booking, bills, folioId, options, onClose }) {
    const t = useT();
    const fmt = useFormat();
    const first = options.extras[0];
    const form = useForm({
        folio_id: String(folioId ?? bills[0].id),
        extra_id: first ? String(first.id) : '',
        quantity: '1',
        unit_price: first ? first.stay_price : '',
        service_date: options.today,
    });
    const extra = options.extras.find((item) => String(item.id) === form.data.extra_id);

    const choose = (value) => {
        const chosen = options.extras.find((item) => String(item.id) === value);
        form.setData((data) => ({ ...data, extra_id: value, unit_price: chosen ? chosen.stay_price : '' }));
    };

    return (
        <FormDialog open onClose={onClose} title={t('ui.billing.extra.title')} description={t('ui.billing.extra.description')} submitLabel={t('ui.billing.extra.submit')} form={form} url={`/admin/bookings/${booking.id}/extras`} disabled={options.extras.length === 0}>
            <div className="form-grid-2">
                {bills.length > 1 ? <SelectField name="folio_id" label={t('ui.billing.bill')} options={billOptions(t, bills)} required {...fieldsOf(form)} /> : null}
                <Field label={t('ui.billing.extra.extra')} error={form.errors.extra_id} required>
                    {(id, aria) => (
                        <select id={id} value={form.data.extra_id} onChange={(e) => choose(e.target.value)} {...aria}>
                            {options.extras.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    )}
                </Field>
                <MoneyField
                    name="unit_price"
                    label={t('ui.billing.extra.price')}
                    currency={booking.currency}
                    required
                    hint={extra ? t('ui.billing.extra.price_hint', { price: fmt.money(extra.price, booking.currency), mode: t(`enums.extra_pricing_mode.${extra.pricing_mode}`), stay: fmt.money(extra.stay_price, booking.currency) }) : null}
                    {...fieldsOf(form)}
                />
                <NumberField name="quantity" label={t('ui.billing.extra.quantity')} min={1} max={999} required {...fieldsOf(form)} />
                <DateField name="service_date" label={t('ui.billing.extra.date')} min={booking.arrival} max={booking.departure} required {...fieldsOf(form)} />
            </div>
            {options.extras.length === 0 ? <p className="form-note">{t('ui.billing.extra.none')}</p> : null}
        </FormDialog>
    );
}

function DiscountDialog({ booking, bills, folioId, options, onClose }) {
    const t = useT();
    const form = useForm({ folio_id: String(folioId ?? bills[0].id), mode: 'percent', value: '', reason: '' });

    return (
        <FormDialog open onClose={onClose} title={t('ui.billing.discount.title')} description={t('ui.billing.discount.description')} submitLabel={t('ui.billing.discount.submit')} form={form} url={`/admin/bookings/${booking.id}/discounts`}>
            <div className="form-grid-2">
                {bills.length > 1 ? <SelectField name="folio_id" label={t('ui.billing.bill')} options={billOptions(t, bills)} required {...fieldsOf(form)} /> : null}
                <SelectField
                    name="mode"
                    label={t('ui.billing.discount.mode')}
                    options={[
                        { value: 'percent', label: t('ui.billing.discount.percent') },
                        { value: 'amount', label: t('ui.billing.discount.amount') },
                    ]}
                    required
                    {...fieldsOf(form)}
                />
                {form.data.mode === 'percent' ? (
                    <TextField name="value" label={t('ui.billing.discount.value_percent')} inputMode="decimal" required {...fieldsOf(form)} />
                ) : (
                    <MoneyField name="value" label={t('ui.billing.discount.value_amount')} currency={booking.currency} required {...fieldsOf(form)} />
                )}
            </div>
            <TextAreaField name="reason" label={t('ui.billing.reason')} required maxLength={500} {...fieldsOf(form)} />
            {options.discount_limit !== null ? <p className="form-note">{t('ui.billing.discount.limit', { percent: options.discount_limit.replace(/\.?0+$/, '') })}</p> : null}
        </FormDialog>
    );
}

function BillToDialog({ booking, bill, onClose }) {
    const t = useT();
    const form = useForm({
        bill_to_name: bill?.bill_to.bill_to_name ?? '',
        bill_to_company: bill?.bill_to.bill_to_company ?? true,
        bill_to_tax_number: bill?.bill_to.bill_to_tax_number ?? '',
        bill_to_address: bill?.bill_to.bill_to_address ?? '',
        bill_to_email: bill?.bill_to.bill_to_email ?? '',
    });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={bill ? t('ui.billing.bill_to.edit_title', { number: bill.position }) : t('ui.billing.bill_to.add_title')}
            description={t('ui.billing.bill_to.description')}
            submitLabel={t('ui.actions.save')}
            form={form}
            url={bill ? `/admin/folios/${bill.id}` : `/admin/bookings/${booking.id}/folios`}
            method={bill ? 'put' : 'post'}
        >
            <div className="form-grid-2">
                <TextField name="bill_to_name" label={t('ui.billing.bill_to.name')} required maxLength={255} {...fieldsOf(form)} />
                <TextField name="bill_to_tax_number" label={t('ui.billing.bill_to.tax_number')} maxLength={64} {...fieldsOf(form)} />
                <TextField name="bill_to_email" type="email" label={t('ui.billing.bill_to.email')} maxLength={255} {...fieldsOf(form)} />
            </div>
            <TextAreaField name="bill_to_address" label={t('ui.billing.bill_to.address')} rows={2} maxLength={500} {...fieldsOf(form)} />
            <SwitchField name="bill_to_company" label={t('ui.billing.bill_to.company')} {...fieldsOf(form)} />
        </FormDialog>
    );
}

function EmailDialog({ dialog, onClose }) {
    const t = useT();
    const form = useForm({ email: dialog.email ?? '' });

    return (
        <FormDialog open onClose={onClose} title={t('ui.billing.email.title', { number: dialog.number })} description={t('ui.billing.email.description')} submitLabel={t('ui.billing.email.submit')} form={form} url={dialog.url}>
            <TextField name="email" type="email" label={t('ui.billing.email.address')} required maxLength={255} {...fieldsOf(form)} />
        </FormDialog>
    );
}

function PayoutDialog({ booking, payout, options, onClose }) {
    const t = useT();
    const form = useForm({ amount: isNegative(payout.outstanding) || isZero(payout.outstanding) ? '' : payout.outstanding, received_on: options.today, reference: '' });

    return (
        <FormDialog open onClose={onClose} title={t('ui.billing.payout.title')} description={t('ui.billing.payout.description', { ota: booking.ota_name ?? 'OTA' })} submitLabel={t('ui.billing.payout.submit')} form={form} url={`/admin/bookings/${booking.id}/ota-payouts`}>
            <div className="form-grid-2">
                <MoneyField name="amount" label={t('ui.billing.payment.amount')} currency={booking.currency} required {...fieldsOf(form)} />
                <DateField name="received_on" label={t('ui.billing.payout.received_on')} max={options.today} required {...fieldsOf(form)} />
                <TextField name="reference" label={t('ui.billing.payment.reference')} maxLength={100} {...fieldsOf(form)} />
            </div>
        </FormDialog>
    );
}

function Totals({ bill, currency, otaName }) {
    const t = useT();
    const fmt = useFormat();
    const { totals } = bill;

    return (
        <div className="quote-total">
            <div className="dim">
                <span>{t('ui.billing.totals.net')}</span>
                <span>{fmt.money(totals.net, currency)}</span>
            </div>
            {bill.taxes.map((tax) => (
                <div key={`${tax.tax_id}-${tax.inclusive}`} className="dim">
                    <span>
                        {tax.name} · {tax.inclusive ? t('ui.billing.totals.included') : t('ui.billing.totals.added')}
                    </span>
                    <span>{fmt.money(tax.amount, currency)}</span>
                </div>
            ))}
            <div className="is-total">
                <span>{t('ui.billing.totals.total')}</span>
                <span>{fmt.money(totals.total, currency)}</span>
            </div>
            {!isZero(totals.prepaid) ? (
                <div>
                    <span>{t('ui.billing.totals.prepaid', { ota: otaName ?? 'OTA' })}</span>
                    <span>{fmt.money(totals.prepaid, currency)}</span>
                </div>
            ) : null}
            <div>
                <span>{t('ui.billing.totals.paid')}</span>
                <span>{fmt.money(totals.paid, currency)}</span>
            </div>
            <div className="is-total">
                <span>{isNegative(totals.balance) ? t('ui.billing.totals.credit') : t('ui.billing.totals.balance')}</span>
                <span>{fmt.money(withoutSign(totals.balance), currency)}</span>
            </div>
        </div>
    );
}

function Charges({ bill, bills, currency, can, onReverse }) {
    const t = useT();
    const fmt = useFormat();
    const others = bills.filter((other) => other.id !== bill.id);
    const dateText = (line) =>
        line.until
            ? `${fmt.stayDate(line.date, { day: 'numeric', month: 'short' })} – ${fmt.stayDate(line.until, { day: 'numeric', month: 'short' })}`
            : fmt.stayDate(line.date, { day: 'numeric', month: 'short' });

    if (bill.lines.length === 0) {
        return <div className="empty">{t('ui.billing.no_charges')}</div>;
    }

    return (
        <div className="table-wrap bill-lines">
            <table className="data">
                <thead>
                    <tr>
                        <th>{t('ui.billing.columns.date')}</th>
                        <th>{t('ui.billing.columns.description')}</th>
                        <th className="num">{t('ui.billing.columns.quantity')}</th>
                        <th className="num">{t('ui.billing.columns.amount')}</th>
                        <th className="num">{t('ui.billing.columns.tax_added')}</th>
                        <th className="th-actions" />
                    </tr>
                </thead>
                <tbody>
                    {bill.lines.map((line, index) => {
                        const correctable = line.line_id !== null && !line.reversed && line.reverses_id === null && can.post_charges;
                        const menu = correctable
                            ? [
                                  ...others.map((other) => ({
                                      key: `move-${other.id}`,
                                      label: t('ui.billing.move_to', { number: other.position }),
                                      icon: ArrowRightLeft,
                                      onClick: () => router.post(`/admin/folio-lines/${line.line_id}/move`, { folio_id: other.id }, { preserveScroll: true }),
                                  })),
                                  { key: 'reverse', label: t('ui.billing.correct'), icon: Undo2, danger: true, onClick: () => onReverse(line) },
                              ]
                            : [];

                        return (
                            <tr key={`${line.kind}-${line.line_id ?? index}`} style={line.reversed ? { opacity: 0.55, textDecoration: 'line-through' } : undefined}>
                                <td className="dim">{dateText(line)}</td>
                                <td>
                                    <div className="dim bill-phone-only">{dateText(line)}</div>
                                    {line.description}
                                    {line.reverses_id !== null ? <span className="cell-tag tag-mute"> {t('ui.billing.correction')}</span> : null}
                                    {line.reason ? <div className="dim" style={{ fontSize: 12 }}>{line.reason}</div> : null}
                                </td>
                                <td className="num">{line.quantity > 1 ? `${fmt.number(line.quantity)} × ${fmt.money(line.unit_price, currency)}` : fmt.number(line.quantity)}</td>
                                <td className="num">{fmt.money(line.amount, currency)}</td>
                                <td className="num dim">{isZero(line.tax_added) ? '—' : fmt.money(line.tax_added, currency)}</td>
                                <td>{menu.length > 0 ? <RowMenu title={line.description} items={menu} /> : null}</td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

function Payments({ bill, currency, can, onRefund, onReverse, onEmail }) {
    const t = useT();
    const fmt = useFormat();

    if (bill.payments.length === 0) {
        return <div className="empty">{t('ui.billing.no_payments')}</div>;
    }

    return (
        <div className="table-wrap bill-payments">
            <table className="data">
                <thead>
                    <tr>
                        <th>{t('ui.billing.columns.date')}</th>
                        <th>{t('ui.billing.columns.receipt')}</th>
                        <th>{t('ui.billing.columns.method')}</th>
                        <th className="num">{t('ui.billing.columns.amount')}</th>
                        <th>{t('ui.billing.columns.by')}</th>
                        <th className="th-actions" />
                    </tr>
                </thead>
                <tbody>
                    {bill.payments.map((payment) => {
                        const isReceipt = payment.kind !== 'reversal';
                        const menu = [
                            isReceipt ? { key: 'print', label: t('ui.billing.print_receipt'), icon: Printer, href: `/admin/payments/${payment.id}/receipt`, external: true } : null,
                            isReceipt ? { key: 'pdf', label: t('ui.billing.download_pdf'), icon: Download, href: `/admin/payments/${payment.id}/receipt/pdf`, external: true } : null,
                            isReceipt && can.record_payments ? { key: 'email', label: t('ui.billing.email_receipt'), icon: Mail, onClick: () => onEmail(payment) } : null,
                            payment.kind === 'payment' && !payment.reversed && can.refund && !isZero(payment.refundable ?? '0') ? { key: 'refund', label: t('ui.billing.refund.action'), icon: RotateCcw, onClick: () => onRefund(payment) } : null,
                            payment.kind !== 'reversal' && !payment.reversed && can.reverse ? { key: 'reverse', label: t('ui.billing.reverse.action'), icon: Ban, danger: true, onClick: () => onReverse(payment) } : null,
                        ].filter(Boolean);

                        return (
                            <tr key={payment.id} style={payment.reversed ? { opacity: 0.55 } : undefined}>
                                <td className="dim">{fmt.dateTime(payment.created_at, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</td>
                                <td>
                                    <span className="mono">{payment.receipt_number ?? '—'}</span>
                                    <span className="chip-list" style={{ display: 'inline-flex', marginLeft: 6 }}>
                                        {payment.kind !== 'payment' ? <span className={`cell-tag ${payment.kind === 'refund' ? 'tag-purple' : 'tag-danger'}`}>{t(`enums.payment_kind.${payment.kind}`)}</span> : null}
                                        {payment.reversed ? <span className="cell-tag tag-danger">{t('ui.billing.reversed')}</span> : null}
                                        {payment.is_deposit && payment.kind === 'payment' ? <span className="cell-tag tag-blue">{t('ui.billing.deposit')}</span> : null}
                                        {payment.is_vcc ? <span className="cell-tag tag-amber">{t('ui.billing.vcc')}</span> : null}
                                    </span>
                                    {payment.reason ? <div className="dim" style={{ fontSize: 12 }}>{payment.reason}</div> : null}
                                </td>
                                <td>
                                    {payment.method}
                                    {payment.reference ? <div className="dim" style={{ fontSize: 12 }}>{payment.reference}</div> : null}
                                </td>
                                <td className="num">
                                    {fmt.money(payment.amount, payment.currency)}
                                    {payment.currency !== currency ? <div className="dim" style={{ fontSize: 12 }}>{fmt.money(payment.hotel_amount, currency)}</div> : null}
                                </td>
                                <td className="dim">{payment.received_by ?? '—'}</td>
                                <td>{menu.length > 0 ? <RowMenu title={payment.receipt_number ?? t(`enums.payment_kind.${payment.kind}`)} items={menu} /> : null}</td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

function Invoices({ bill, currency, can, onCredit, onEmail }) {
    const t = useT();
    const fmt = useFormat();

    if (bill.invoices.length === 0) {
        return null;
    }

    return (
        <div className="table-wrap bill-invoices">
            <table className="data">
                <thead>
                    <tr>
                        <th>{t('ui.billing.columns.number')}</th>
                        <th>{t('ui.billing.columns.date')}</th>
                        <th className="num">{t('ui.billing.columns.total')}</th>
                        <th>{t('ui.billing.columns.status')}</th>
                        <th className="th-actions" />
                    </tr>
                </thead>
                <tbody>
                    {bill.invoices.map((invoice) => {
                        const menu = [
                            { key: 'print', label: t('ui.billing.print'), icon: Printer, href: `/admin/invoices/${invoice.id}`, external: true },
                            { key: 'pdf', label: t('ui.billing.download_pdf'), icon: Download, href: `/admin/invoices/${invoice.id}/pdf`, external: true },
                            can.record_payments ? { key: 'email', label: t('ui.billing.email_document'), icon: Mail, onClick: () => onEmail(invoice) } : null,
                            invoice.type === 'invoice' && !invoice.credited_by && can.credit ? { key: 'credit', label: t('ui.billing.credit.action'), icon: Ban, danger: true, onClick: () => onCredit(invoice) } : null,
                        ].filter(Boolean);

                        return (
                            <tr key={invoice.id}>
                                <td>
                                    <a href={`/admin/invoices/${invoice.id}`} target="_blank" rel="noreferrer" className="mono">
                                        {invoice.number}
                                    </a>
                                    <span className="dim" style={{ marginLeft: 6 }}>
                                        {t(`enums.invoice_type.${invoice.type}`)}
                                    </span>
                                </td>
                                <td className="dim">{fmt.stayDate(invoice.business_date)}</td>
                                <td className="num">{fmt.money(invoice.total, currency)}</td>
                                <td>
                                    {invoice.credited_by ? <span className="cell-tag tag-mute">{t('ui.billing.credited_by', { number: invoice.credited_by })}</span> : null}
                                    {invoice.credit_for ? <span className="cell-tag tag-purple">{t('ui.billing.cancels', { number: invoice.credit_for })}</span> : null}
                                    {invoice.type === 'invoice' && !invoice.credited_by ? <span className="cell-tag tag-green">{t('ui.billing.in_force')}</span> : null}
                                </td>
                                <td>
                                    <RowMenu title={invoice.number} items={menu} />
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

function BillCard({ bill, bills, booking, can, onDialog }) {
    const t = useT();
    const many = bills.length > 1;

    return (
        <section className="card" style={{ marginBottom: 14 }}>
            <header className="card-head">
                <div className="card-head-l">
                    <ReceiptText size={16} strokeWidth={1.7} />
                    <h2>{many ? t('ui.billing.bill_title', { number: bill.position, name: bill.bill_to.name }) : t('ui.billing.bill_for', { name: bill.bill_to.name })}</h2>
                    {bill.bill_to.bill_to_company ? <span className="cell-tag tag-blue">{t('ui.billing.company')}</span> : null}
                    {bill.invoice_in_force ? <span className="count-pill">{bill.invoice_in_force}</span> : null}
                </div>
                <div className="card-head-r">
                    {can.manage_bills && (bill.position > 1 || bill.bill_to.bill_to_name) ? (
                        <button type="button" className="link-btn" onClick={() => onDialog({ type: 'bill_to', bill })}>
                            <Pencil size={13} strokeWidth={1.8} /> {t('ui.billing.bill_to.edit')}
                        </button>
                    ) : null}
                    {can.invoice ? (
                        <Button variant="ghost" onClick={() => router.post(`/admin/folios/${bill.id}/invoices`, {}, { preserveScroll: true })} disabled={Boolean(bill.invoice_in_force)}>
                            <FileText size={14} strokeWidth={1.8} /> {t('ui.billing.issue_invoice')}
                        </Button>
                    ) : null}
                    {can.record_payments ? (
                        <Button onClick={() => onDialog({ type: 'payment', folioId: bill.id })}>
                            <Wallet size={14} strokeWidth={1.8} /> {t('ui.billing.payment.action')}
                        </Button>
                    ) : null}
                </div>
            </header>

            {bill.invoice_outdated ? (
                <div className="callout callout-warn" style={{ margin: '14px 20px 0' }}>
                    {t('ui.billing.invoice_outdated', { number: bill.invoice_in_force })}
                </div>
            ) : null}

            <Charges bill={bill} bills={bills} currency={booking.currency} can={can} onReverse={(line) => onDialog({ type: 'reason', title: t('ui.billing.correct_title', { name: line.description }), description: t('ui.billing.correct_description'), confirm: t('ui.billing.correct'), url: `/admin/folio-lines/${line.line_id}/reverse` })} />

            <div className="bill-foot">
                <div>
                    <h3 className="bill-sub">{t('ui.billing.payments')}</h3>
                    <Payments
                        bill={bill}
                        currency={booking.currency}
                        can={can}
                        onRefund={(payment) => onDialog({ type: 'refund', payment })}
                        onReverse={(payment) => onDialog({ type: 'reason', title: t('ui.billing.reverse.title', { number: payment.receipt_number ?? '' }), description: t('ui.billing.reverse.description'), confirm: t('ui.billing.reverse.action'), url: `/admin/payments/${payment.id}/reverse` })}
                        onEmail={(payment) => onDialog({ type: 'email', number: payment.receipt_number, email: bill.bill_to.bill_to_email ?? booking.guest_email, url: `/admin/payments/${payment.id}/receipt/email` })}
                    />
                    {bill.invoices.length > 0 ? <h3 className="bill-sub">{t('ui.billing.invoices')}</h3> : null}
                    <Invoices
                        bill={bill}
                        currency={booking.currency}
                        can={can}
                        onCredit={(invoice) => onDialog({ type: 'reason', title: t('ui.billing.credit.title', { number: invoice.number }), description: t('ui.billing.credit.description'), confirm: t('ui.billing.credit.action'), url: `/admin/invoices/${invoice.id}/credit` })}
                        onEmail={(invoice) => onDialog({ type: 'email', number: invoice.number, email: invoice.email, url: `/admin/invoices/${invoice.id}/email` })}
                    />
                </div>
                <Totals bill={bill} currency={booking.currency} otaName={booking.ota_name} />
            </div>
        </section>
    );
}

function PayoutCard({ booking, payout, can, onDialog }) {
    const t = useT();
    const fmt = useFormat();

    return (
        <section className="card" style={{ marginBottom: 14 }}>
            <header className="card-head">
                <div className="card-head-l">
                    <h2>{t('ui.billing.payout.card', { ota: booking.ota_name ?? 'OTA' })}</h2>
                    {booking.vcc_charged ? <span className="cell-tag tag-amber">{t('ui.billing.vcc_charged')}</span> : null}
                </div>
                <div className="card-head-r">
                    {can.record_payments ? (
                        <Button variant="ghost" onClick={() => onDialog({ type: 'payout' })}>
                            <Plus size={14} strokeWidth={1.8} /> {t('ui.billing.payout.action')}
                        </Button>
                    ) : null}
                </div>
            </header>
            <div className="card-pad">
                <dl className="kv-list">
                    <div>
                        <dt>{t('ui.billing.payout.commission')}</dt>
                        <dd>{fmt.money(payout.commission, booking.currency)}</dd>
                    </div>
                    <div>
                        <dt>{t('ui.billing.payout.expected')}</dt>
                        <dd>{fmt.money(payout.expected, booking.currency)}</dd>
                    </div>
                    <div>
                        <dt>{t('ui.billing.payout.received')}</dt>
                        <dd>{fmt.money(payout.received, booking.currency)}</dd>
                    </div>
                    <div>
                        <dt>{t('ui.billing.payout.outstanding')}</dt>
                        <dd>
                            <b>{fmt.money(payout.outstanding, booking.currency)}</b>
                        </dd>
                    </div>
                </dl>
                {payout.rows.length > 0 ? (
                    <ul className="notice-list" style={{ marginTop: 10 }}>
                        {payout.rows.map((row) => (
                            <li key={row.id} style={{ background: 'var(--bg-2)', color: 'var(--ink-2)', display: 'flex', justifyContent: 'space-between', gap: 10, alignItems: 'center' }}>
                                <span style={row.reversed ? { textDecoration: 'line-through' } : undefined}>
                                    {fmt.stayDate(row.received_on)} · {fmt.money(row.amount, booking.currency)}
                                    {row.reference ? ` · ${row.reference}` : ''}
                                    {row.kind === 'reversal' ? ` · ${t('enums.ota_payout_kind.reversal')}: ${row.reason}` : ''}
                                </span>
                                {row.kind === 'payout' && !row.reversed && can.reverse ? (
                                    <button
                                        type="button"
                                        className="link-btn"
                                        onClick={() => onDialog({ type: 'reason', title: t('ui.billing.payout.reverse_title'), description: t('ui.billing.reverse.description'), confirm: t('ui.billing.reverse.action'), url: `/admin/ota-payouts/${row.id}/reverse` })}
                                    >
                                        {t('ui.billing.reverse.action')}
                                    </button>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                ) : null}
            </div>
        </section>
    );
}

function Routing({ rooms, bills, can }) {
    const t = useT();

    if (bills.length < 2 || rooms.length === 0) {
        return null;
    }

    return (
        <section className="card" style={{ marginBottom: 14 }}>
            <header className="card-head">
                <div className="card-head-l">
                    <SplitSquareHorizontal size={16} strokeWidth={1.7} />
                    <h2>{t('ui.billing.routing.title')}</h2>
                </div>
            </header>
            <div className="card-pad">
                <p className="form-note" style={{ margin: 0 }}>
                    {t('ui.billing.routing.description')}
                </p>
                {rooms.map((room) => (
                    <div key={room.id} className="form-grid-2" style={{ alignItems: 'center' }}>
                        <span>{t('ui.billing.routing.room', { number: room.position, type: room.type ?? '' })}</span>
                        <select
                            aria-label={t('ui.billing.routing.room', { number: room.position, type: room.type ?? '' })}
                            value={String(room.folio_id ?? bills[0].id)}
                            disabled={!can.manage_bills}
                            onChange={(e) => router.patch(`/admin/booking-rooms/${room.id}/folio`, { folio_id: e.target.value === String(bills[0].id) ? null : e.target.value }, { preserveScroll: true })}
                        >
                            {billOptions(t, bills).map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                ))}
            </div>
        </section>
    );
}

/**
 * A booking's bills (FR-7.1–7.14): charges with their taxes, payments, refunds and corrections,
 * invoices and credit notes, split bills and, for OTA-collected bookings, the payout. Every
 * amount comes from the server; the page never does money maths.
 */
export default function BookingBill({ booking, guest, bills, totals, rooms, payout, options, can }) {
    const t = useT();
    const fmt = useFormat();
    const [dialog, setDialog] = useState(null);
    const close = () => setDialog(null);
    const context = { ...booking, guest_email: guest.email };

    return (
        <>
            <Head title={`${t('ui.billing.title')} · ${booking.number}`} />
            <PageHeader
                eyebrow={t('ui.bookings.eyebrow', { number: booking.number })}
                title={t('ui.billing.page_title', { name: guest.name })}
                subtitle={`${fmt.stayDate(booking.arrival)} – ${fmt.stayDate(booking.departure)} · ${t.choice('ui.bookings.nights', booking.nights, { count: fmt.number(booking.nights) })}`}
                primaryAction={
                    <div className="chip-list">
                        <Button variant="ghost" href={`/admin/bookings/${booking.id}`}>
                            <ArrowLeft size={15} strokeWidth={1.8} /> {t('ui.billing.back')}
                        </Button>
                        {can.post_charges ? (
                            <Button variant="ghost" onClick={() => setDialog({ type: 'extra' })}>
                                <FilePlus2 size={15} strokeWidth={1.8} /> {t('ui.billing.extra.action')}
                            </Button>
                        ) : null}
                        {can.discount ? (
                            <Button variant="ghost" onClick={() => setDialog({ type: 'discount' })}>
                                <Percent size={15} strokeWidth={1.8} /> {t('ui.billing.discount.action')}
                            </Button>
                        ) : null}
                        {can.manage_bills ? (
                            <Button variant="ghost" onClick={() => setDialog({ type: 'bill_to', bill: null })}>
                                <SplitSquareHorizontal size={15} strokeWidth={1.8} /> {t('ui.billing.split')}
                            </Button>
                        ) : null}
                        {can.record_payments ? (
                            <Button onClick={() => setDialog({ type: 'payment', folioId: bills[0].id })}>
                                <Wallet size={15} strokeWidth={1.8} /> {t('ui.billing.payment.action')}
                            </Button>
                        ) : null}
                    </div>
                }
            />

            <section className="stat-row dash-kpi">
                <article className="stat">
                    <div className="stat-label">{t('ui.billing.summary.total')}</div>
                    <div className="stat-value">{fmt.money(totals.total, booking.currency)}</div>
                    <div className="stat-meta">
                        <StatusBadge value={booking.payment_status} map="payment_status" />
                    </div>
                </article>
                <article className="stat">
                    <div className="stat-label">{t('ui.billing.summary.paid')}</div>
                    <div className="stat-value">{fmt.money(totals.paid, booking.currency)}</div>
                    {!isZero(totals.prepaid) ? (
                        <div className="stat-meta">
                            <span className="kvchip">{t('ui.billing.totals.prepaid', { ota: booking.ota_name ?? 'OTA' })}</span>
                        </div>
                    ) : null}
                </article>
                <article className={`stat${isNegative(totals.balance) ? '' : isZero(totals.balance) ? ' stat-good' : ' stat-warn'}`}>
                    <div className="stat-label">{isNegative(totals.balance) ? t('ui.billing.totals.credit') : t('ui.billing.totals.balance')}</div>
                    <div className="stat-value">{fmt.money(withoutSign(totals.balance), booking.currency)}</div>
                    {options.second_currency && !isZero(totals.balance) ? (
                        <div className="stat-meta">
                            <span className="kvchip">{t('ui.billing.payment.rate', { second: options.second_currency, rate: fmt.decimal(plainRate(options.exchange_rate)), main: options.currency })}</span>
                        </div>
                    ) : null}
                </article>
                <article className="stat">
                    <div className="stat-label">{t('ui.billing.summary.bills')}</div>
                    <div className="stat-value">{fmt.number(bills.length)}</div>
                    <div className="stat-meta">
                        <Link href={`/admin/bookings/${booking.id}`} className="kvchip">
                            {t(`enums.booking_status.${booking.status}`)}
                        </Link>
                    </div>
                </article>
            </section>

            {payout ? <PayoutCard booking={booking} payout={payout} can={can} onDialog={setDialog} /> : null}
            <Routing rooms={rooms} bills={bills} can={can} />
            {bills.map((bill) => (
                <BillCard key={bill.id} bill={bill} bills={bills} booking={context} can={can} onDialog={setDialog} />
            ))}

            {dialog?.type === 'payment' ? <PaymentDialog booking={booking} bills={bills} folioId={dialog.folioId} options={options} can={can} onClose={close} /> : null}
            {dialog?.type === 'refund' ? <RefundDialog payment={dialog.payment} onClose={close} /> : null}
            {dialog?.type === 'extra' ? <ExtraDialog booking={booking} bills={bills} folioId={bills[0].id} options={options} onClose={close} /> : null}
            {dialog?.type === 'discount' ? <DiscountDialog booking={booking} bills={bills} folioId={bills[0].id} options={options} onClose={close} /> : null}
            {dialog?.type === 'bill_to' ? <BillToDialog booking={booking} bill={dialog.bill} onClose={close} /> : null}
            {dialog?.type === 'email' ? <EmailDialog dialog={dialog} onClose={close} /> : null}
            {dialog?.type === 'payout' ? <PayoutDialog booking={booking} payout={payout} options={options} onClose={close} /> : null}
            {dialog?.type === 'reason' ? <ReasonDialog key={dialog.url} dialog={dialog} onClose={close} /> : null}
        </>
    );
}

BookingBill.layout = (page) => <AdminLayout>{page}</AdminLayout>;
