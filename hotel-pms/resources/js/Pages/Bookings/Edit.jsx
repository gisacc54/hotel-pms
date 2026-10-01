import { Head, useForm } from '@inertiajs/react';
import { Check, LoaderCircle, X } from 'lucide-react';
import { useState } from 'react';
import Button from '../../Components/Button';
import { SelectField } from '../../Components/FormFields';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';
import RoomsEditor, { QuoteTotals, quoteKey } from './RoomsEditor';

/**
 * Change a booking's stay (FR-4.7) until check-in: dates, rooms, room types, rate plans and
 * guests, priced again by the server with the booking's own nights counted as free. Only for
 * direct bookings; OTA bookings change on the OTA (FR-4.9).
 */
export default function BookingsEdit({ booking, rooms: initialRooms, roomTypes, ratePlans, sourceOptions, range }) {
    const t = useT();
    const fmt = useFormat();
    const [rooms, setRooms] = useState(initialRooms);
    const [quote, setQuote] = useState(null);
    const { data, setData, put, processing, errors, transform } = useForm({ source: booking.source });
    const ready = Boolean(quote?.bookable) && quote.key === quoteKey(rooms);

    const submit = () => {
        transform((form) => ({ ...form, rooms }));
        put(`/admin/bookings/${booking.id}`);
    };

    return (
        <>
            <Head title={t('ui.bookings.edit.title', { number: booking.number })} />
            <PageHeader
                title={t('ui.bookings.edit.title', { number: booking.number })}
                status={t('ui.bookings.edit.status')}
                subtitle={booking.guest}
                primaryAction={
                    <Button variant="ghost" href={`/admin/bookings/${booking.id}`}>
                        <X size={15} strokeWidth={1.8} /> {t('ui.actions.cancel')}
                    </Button>
                }
            />

            <div className="booking-grid">
                <div>
                    <section className="card">
                        <div className="card-pad">
                            <SelectField name="source" label={t('ui.bookings.fields.source')} options={sourceOptions} required data={data} setData={setData} errors={errors} />
                            <RoomsEditor rooms={rooms} setRooms={setRooms} roomTypes={roomTypes} ratePlans={ratePlans} range={range} errors={errors} bookingId={booking.id} onQuote={setQuote} />
                        </div>
                        <div className="form-foot">
                            <span className="hint">{quote && !quote.bookable ? t('ui.bookings.not_bookable') : t('ui.bookings.edit.note')}</span>
                            <div className="form-foot-actions">
                                <Button onClick={submit} disabled={processing || !ready} className={processing ? 'is-loading' : ''}>
                                    {processing ? <LoaderCircle size={15} className="spin" /> : <Check size={15} strokeWidth={1.8} />} {t('ui.bookings.edit.save')}
                                </Button>
                            </div>
                        </div>
                    </section>
                </div>

                <aside className="booking-aside">
                    <section className="card">
                        <header className="card-head">
                            <div className="card-head-l">
                                <h2>{t('ui.bookings.summary')}</h2>
                            </div>
                        </header>
                        <dl className="kv-list">
                            <div>
                                <dt>{t('ui.bookings.edit.current_total')}</dt>
                                <dd>{fmt.money(booking.total_amount, booking.currency)}</dd>
                            </div>
                        </dl>
                        {quote ? (
                            <div className="card-pad" style={{ borderTop: '1px solid var(--line)' }}>
                                <QuoteTotals totals={quote} currency={quote.currency} />
                            </div>
                        ) : null}
                    </section>
                </aside>
            </div>
        </>
    );
}

BookingsEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
