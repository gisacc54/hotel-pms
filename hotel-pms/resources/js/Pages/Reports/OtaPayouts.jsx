import { Head, Link } from '@inertiajs/react';
import PageHeader from '../../Components/PageHeader';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import { isZero } from '../Bookings/RoomsEditor';

/**
 * Expected OTA payouts (FR-7.14, FR-9.7): bookings an OTA collected, what it owes the hotel (room
 * charges less commission), what reached the bank and what is outstanding.
 */
export default function OtaPayouts({ rows, show, currency, totals }) {
    const t = useT();
    const fmt = useFormat();
    const stats = ['expected', 'received', 'outstanding'];

    return (
        <>
            <Head title={t('ui.reports.ota_payouts.title')} />
            <PageHeader title={t('ui.reports.ota_payouts.title')} subtitle={t('ui.reports.ota_payouts.subtitle')} />

            <section className="stat-row" style={{ gridTemplateColumns: 'repeat(3, minmax(0, 1fr))' }}>
                {stats.map((key) => (
                    <article key={key} className="stat">
                        <div className="stat-label">{t(`ui.reports.ota_payouts.${key}`)}</div>
                        <div className="stat-value">{fmt.money(totals[key], currency)}</div>
                    </article>
                ))}
            </section>

            <section className="card">
                <header className="card-head">
                    <div className="card-head-l">
                        <h2>{t('ui.reports.ota_payouts.bookings')}</h2>
                        <span className="count-pill">{rows.length}</span>
                    </div>
                    <div className="card-head-r">
                        <div className="filter-tabs">
                            {['pending', 'all'].map((value) => (
                                <Link key={value} href="/admin/reports/ota-payouts" data={value === 'all' ? { show: 'all' } : {}} className={`filter${show === value ? ' is-active' : ''}`} aria-current={show === value ? 'page' : undefined} preserveScroll>
                                    {t(`ui.reports.ota_payouts.show_${value}`)}
                                </Link>
                            ))}
                        </div>
                    </div>
                </header>
                {rows.length === 0 ? (
                    <div className="empty">{show === 'pending' ? t('ui.reports.ota_payouts.none_pending') : t('ui.reports.ota_payouts.none')}</div>
                ) : (
                    <div className="table-wrap">
                        <table className="data">
                            <thead>
                                <tr>
                                    <th>{t('ui.reports.ota_payouts.booking')}</th>
                                    <th>{t('ui.reports.ota_payouts.ota')}</th>
                                    <th>{t('ui.reports.ota_payouts.stay')}</th>
                                    <th className="num">{t('ui.reports.ota_payouts.expected')}</th>
                                    <th className="num">{t('ui.reports.ota_payouts.received')}</th>
                                    <th className="num">{t('ui.reports.ota_payouts.outstanding')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr key={row.id}>
                                        <td>
                                            <Link href={`/admin/bookings/${row.id}/bill`} className="id-cell-text">
                                                <span className="id-cell-name">{row.guest}</span>
                                                <span className="id-cell-sub mono">{row.number}</span>
                                            </Link>
                                        </td>
                                        <td>
                                            {row.ota_name ?? '—'}
                                            {row.ota_reservation_code ? <div className="dim mono" style={{ fontSize: 12 }}>{row.ota_reservation_code}</div> : null}
                                        </td>
                                        <td className="dim">
                                            {fmt.stayDate(row.arrival, { day: 'numeric', month: 'short' })} – {fmt.stayDate(row.departure, { day: 'numeric', month: 'short', year: 'numeric' })}
                                            <div>
                                                <StatusBadge value={row.status} map="booking_status" />
                                            </div>
                                        </td>
                                        <td className="num">
                                            {fmt.money(row.expected, currency)}
                                            {!isZero(row.commission) ? <div className="dim" style={{ fontSize: 12 }}>{t('ui.reports.ota_payouts.commission', { amount: fmt.money(row.commission, currency) })}</div> : null}
                                        </td>
                                        <td className="num">{fmt.money(row.received, currency)}</td>
                                        <td className="num">
                                            <b>{fmt.money(row.outstanding, currency)}</b>
                                        </td>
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

OtaPayouts.layout = (page) => <AdminLayout>{page}</AdminLayout>;
