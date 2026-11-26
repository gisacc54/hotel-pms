import { Head, Link, router } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import Button from '../../Components/Button';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

/**
 * End-of-day report (FR-9.4): one hotel date's payments, refunds and corrections by payment method
 * (what each drawer or account should hold) and by staff member, with every entry. Corrections
 * count on the day they were entered, so a closed day never changes.
 */
export default function EndOfDay({ report, today }) {
    const t = useT();
    const fmt = useFormat();
    const { totals, currency } = report;
    const stats = [
        { key: 'received', value: totals.received },
        { key: 'refunded', value: totals.refunded },
        { key: 'reversed', value: totals.reversed },
        { key: 'net', value: totals.net },
    ];

    return (
        <>
            <Head title={t('ui.reports.end_of_day.title')} />
            <PageHeader
                title={t('ui.reports.end_of_day.title')}
                subtitle={t('ui.reports.end_of_day.subtitle', { date: fmt.stayDate(report.date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) })}
                primaryAction={
                    <div className="chip-list">
                        <input
                            type="date"
                            aria-label={t('ui.reports.end_of_day.date')}
                            value={report.date}
                            max={today}
                            onChange={(e) => e.target.value && router.get('/admin/reports/end-of-day', { date: e.target.value }, { preserveState: true })}
                            style={{ height: 36 }}
                        />
                        <Button variant="ghost" href={`/admin/reports/end-of-day/print?date=${report.date}`} external target="_blank" rel="noreferrer">
                            <Printer size={15} strokeWidth={1.8} /> {t('ui.billing.print')}
                        </Button>
                        <Button variant="ghost" href={`/admin/reports/end-of-day/pdf?date=${report.date}`} external target="_blank" rel="noreferrer">
                            <Download size={15} strokeWidth={1.8} /> {t('ui.billing.download_pdf')}
                        </Button>
                    </div>
                }
            />

            <section className="stat-row dash-kpi">
                {stats.map((stat) => (
                    <article key={stat.key} className="stat">
                        <div className="stat-label">{t(`ui.reports.end_of_day.${stat.key}`)}</div>
                        <div className="stat-value">{fmt.money(stat.value, currency)}</div>
                    </article>
                ))}
            </section>

            <div style={{ display: 'grid', gap: 14 }}>
                <section className="card">
                    <header className="card-head">
                        <div className="card-head-l">
                            <h2>{t('ui.reports.end_of_day.by_method')}</h2>
                        </div>
                    </header>
                    {report.methods.length === 0 ? (
                        <div className="empty">{t('ui.reports.end_of_day.empty')}</div>
                    ) : (
                        <div className="table-wrap">
                            <table className="data">
                                <thead>
                                    <tr>
                                        <th>{t('ui.billing.columns.method')}</th>
                                        <th className="num">{t('ui.reports.end_of_day.count')}</th>
                                        <th className="num">{t('ui.reports.end_of_day.received')}</th>
                                        <th className="num">{t('ui.reports.end_of_day.refunded')}</th>
                                        <th className="num">{t('ui.reports.end_of_day.reversed')}</th>
                                        <th className="num">{t('ui.reports.end_of_day.net')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.methods.map((method) => (
                                        <tr key={`${method.method}-${method.currency}`}>
                                            <td>
                                                {method.method} <span className="dim">{method.currency}</span>
                                            </td>
                                            <td className="num">{fmt.number(method.count)}</td>
                                            <td className="num">{fmt.money(method.received, method.currency)}</td>
                                            <td className="num">{fmt.money(method.refunded, method.currency)}</td>
                                            <td className="num">{fmt.money(method.reversed, method.currency)}</td>
                                            <td className="num">
                                                <b>{fmt.money(method.net, method.currency)}</b>
                                                {method.currency !== currency ? <div className="dim">{fmt.money(method.net_main, currency)}</div> : null}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section className="card">
                    <header className="card-head">
                        <div className="card-head-l">
                            <h2>{t('ui.reports.end_of_day.by_staff')}</h2>
                        </div>
                    </header>
                    {report.staff.length === 0 ? (
                        <div className="empty">{t('ui.reports.end_of_day.empty')}</div>
                    ) : (
                        <div className="table-wrap">
                            <table className="data">
                                <thead>
                                    <tr>
                                        <th>{t('ui.reports.end_of_day.staff')}</th>
                                        <th className="num">{t('ui.reports.end_of_day.entries')}</th>
                                        <th className="num">{t('ui.reports.end_of_day.net')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.staff.map((member) => (
                                        <tr key={member.name ?? 'system'}>
                                            <td>{member.name ?? '—'}</td>
                                            <td className="num">{fmt.number(member.count)}</td>
                                            <td className="num">{fmt.money(member.net, currency)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>

            <section className="card" style={{ marginTop: 14 }}>
                <header className="card-head">
                    <div className="card-head-l">
                        <h2>{t('ui.reports.end_of_day.entries_title')}</h2>
                        <span className="count-pill">{report.rows.length}</span>
                    </div>
                </header>
                {report.rows.length === 0 ? (
                    <div className="empty">{t('ui.reports.end_of_day.empty')}</div>
                ) : (
                    <div className="table-wrap">
                        <table className="data">
                            <thead>
                                <tr>
                                    <th>{t('ui.reports.end_of_day.time')}</th>
                                    <th>{t('ui.billing.columns.receipt')}</th>
                                    <th>{t('ui.reports.end_of_day.booking')}</th>
                                    <th>{t('ui.billing.columns.method')}</th>
                                    <th className="num">{t('ui.billing.columns.amount')}</th>
                                    <th>{t('ui.reports.end_of_day.staff')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {report.rows.map((row) => (
                                    <tr key={row.id}>
                                        <td className="dim">{fmt.dateTime(row.time, { hour: '2-digit', minute: '2-digit' })}</td>
                                        <td>
                                            <span className="mono">{row.receipt_number ?? '—'}</span>
                                            {row.kind !== 'payment' ? <span className={`cell-tag ${row.kind === 'refund' ? 'tag-purple' : 'tag-danger'}`} style={{ marginLeft: 6 }}>{t(`enums.payment_kind.${row.kind}`)}</span> : null}
                                            {row.reason ? <div className="dim" style={{ fontSize: 12 }}>{row.reason}</div> : null}
                                        </td>
                                        <td>
                                            <Link href={`/admin/bookings/${row.booking_id}/bill`} className="mono">
                                                {row.booking}
                                            </Link>
                                            <div className="dim" style={{ fontSize: 12 }}>
                                                {row.guest}
                                            </div>
                                        </td>
                                        <td>
                                            {row.method}
                                            {row.reference ? <div className="dim" style={{ fontSize: 12 }}>{row.reference}</div> : null}
                                        </td>
                                        <td className="num">{fmt.money(row.amount, row.currency)}</td>
                                        <td className="dim">{row.staff ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </>
    );
}

EndOfDay.layout = (page) => <AdminLayout>{page}</AdminLayout>;
