import { Head, Link, router, useForm } from '@inertiajs/react';
import { BadgeCheck, CalendarPlus, Eye, GitMerge, IdCard, Mail, MessageCircle, Pencil, Phone, Plus } from 'lucide-react';
import { useState } from 'react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import DataTable from '../../Components/DataTable';
import { DateField, SelectField, SwitchField, TextField } from '../../Components/FormFields';
import Modal from '../../Components/Modal';
import PageHeader from '../../Components/PageHeader';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { initials } from '../../lib/format';
import { postJson } from '../../lib/http';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

function DocumentDialog({ open, onClose, guestId, documentTypes, countries }) {
    const t = useT();
    const { data, setData, post, processing, errors, reset } = useForm({ type: 'passport', number: '', issuing_country: '', expiry_date: '', verified: true });
    const props = { data, setData, errors };

    const close = () => {
        reset();
        onClose();
    };

    return (
        <Modal
            open={open}
            onClose={close}
            title={t('ui.guests.documents.add')}
            description={t('ui.guests.documents.add_help')}
            footer={
                <>
                    <Button variant="ghost" onClick={close}>
                        {t('ui.actions.cancel')}
                    </Button>
                    <Button onClick={() => post(`/admin/guests/${guestId}/documents`, { preserveScroll: true, onSuccess: close })} disabled={processing}>
                        {t('ui.guests.documents.save')}
                    </Button>
                </>
            }
        >
            <div className="form-grid-2">
                <SelectField name="type" label={t('ui.guests.fields.document_type')} options={documentTypes} required {...props} />
                <TextField name="number" label={t('ui.guests.fields.document_number')} maxLength={50} autoComplete="off" required {...props} />
                <SelectField name="issuing_country" label={t('ui.guests.fields.issuing_country')} options={countries} placeholder={t('ui.guests.placeholders.country')} {...props} />
                <DateField name="expiry_date" label={t('ui.guests.fields.expiry_date')} {...props} />
            </div>
            <SwitchField name="verified" label={t('ui.guests.fields.verified')} hint={t('ui.guests.hints.verified')} {...props} />
        </Modal>
    );
}

/**
 * Guest profile (FR-6.1–6.4), after the template's customer profile: banner with quick actions,
 * KPI tiles, details and ID documents side by side, stay history, and possible duplicates.
 */
export default function GuestsShow({ guest, stats, documents, bookings, duplicates, can, countries, documentTypes }) {
    const t = useT();
    const fmt = useFormat();
    const [revealed, setRevealed] = useState({});
    const [documentOpen, setDocumentOpen] = useState(false);
    const phoneDigits = (guest.phone ?? '').replace(/\D+/g, '');

    const reveal = async (doc) => {
        const response = await postJson(`/admin/guests/${guest.id}/documents/${doc.id}/reveal`);

        if (response.ok) {
            setRevealed((current) => ({ ...current, [doc.id]: response.data.number }));
        }
    };

    const bookingColumns = [
        {
            key: 'number',
            label: t('ui.bookings.fields.number'),
            render: (row) => (
                <Link href={`/admin/bookings/${row.id}`} className="mono">
                    {row.number}
                </Link>
            ),
        },
        { key: 'dates', label: t('ui.bookings.fields.dates'), render: (row) => `${fmt.stayDate(row.arrival)} – ${fmt.stayDate(row.departure)}` },
        { key: 'nights', label: t('ui.bookings.fields.nights'), align: 'right', render: (row) => fmt.number(row.nights) },
        { key: 'status', label: t('ui.bookings.fields.status'), render: (row) => <StatusBadge value={row.status} map="booking_status" /> },
        { key: 'total_amount', label: t('ui.bookings.fields.total'), align: 'right', render: (row) => fmt.money(row.total_amount, stats.currency) },
    ];

    return (
        <>
            <Head title={guest.name} />
            <PageHeader
                eyebrow={t('ui.guests.eyebrow', { id: guest.id })}
                eyebrowMuted={t('ui.guests.added', { date: fmt.dateTime(guest.created_at, { day: 'numeric', month: 'short', year: 'numeric' }) })}
                title={guest.name}
                subtitle={t('ui.guests.summary', { stays: fmt.number(stats.stays), nights: fmt.number(stats.nights) })}
                primaryAction={
                    <div className="chip-list">
                        {can.edit ? (
                            <Button variant="ghost" href={`/admin/guests/${guest.id}/edit`}>
                                <Pencil size={15} strokeWidth={1.8} /> {t('ui.actions.edit')}
                            </Button>
                        ) : null}
                        {can.edit && !guest.merged_into ? (
                            <Button href={`/admin/bookings/create?guest_id=${guest.id}`}>
                                <CalendarPlus size={15} strokeWidth={1.8} /> {t('ui.guests.new_booking')}
                            </Button>
                        ) : null}
                    </div>
                }
            />

            {guest.merged_into ? (
                <div className="callout callout-warn" style={{ marginBottom: 14 }}>
                    {t('ui.guests.merged_notice')} <Link href={`/admin/guests/${guest.merged_into.id}`}>{guest.merged_into.name}</Link>
                </div>
            ) : null}

            <section className="profile-banner">
                <div className="profile-banner-l">
                    <div className="profile-avatar-lg">{initials(guest.name)}</div>
                    <div>
                        <div className="profile-banner-name">{guest.name}</div>
                        <div className="profile-banner-meta">
                            {guest.nationality ? <span className="cell-tag tag-purple">{guest.nationality_name}</span> : null}
                            {documents.some((doc) => doc.verified_at) ? <span className="cell-tag tag-perm">{t('ui.guests.id_verified')}</span> : null}
                            {guest.city ? (
                                <>
                                    <span className="dim">·</span>
                                    <span>{guest.city}</span>
                                </>
                            ) : null}
                        </div>
                    </div>
                </div>
                <div className="profile-banner-r">
                    {guest.phone ? (
                        <a className="profile-quick" href={`tel:${guest.phone}`}>
                            <Phone size={15} strokeWidth={1.7} /> {t('ui.guests.quick.call')}
                        </a>
                    ) : null}
                    {phoneDigits.length >= 7 ? (
                        <a className="profile-quick" href={`https://wa.me/${phoneDigits}`} target="_blank" rel="noreferrer">
                            <MessageCircle size={15} strokeWidth={1.7} /> {t('ui.guests.quick.whatsapp')}
                        </a>
                    ) : null}
                    {guest.email ? (
                        <a className="profile-quick" href={`mailto:${guest.email}`}>
                            <Mail size={15} strokeWidth={1.7} /> {t('ui.guests.quick.email')}
                        </a>
                    ) : null}
                </div>
            </section>

            <section className="stat-row dash-kpi">
                <article className="stat">
                    <div className="stat-label">{t('ui.guests.stats.stays')}</div>
                    <div className="stat-value">{fmt.number(stats.stays)}</div>
                    <div className="stat-meta">
                        <span className="kvchip">
                            <b>{fmt.number(stats.upcoming)}</b> {t('ui.guests.stats.upcoming')}
                        </span>
                    </div>
                </article>
                <article className="stat">
                    <div className="stat-label">{t('ui.guests.stats.nights')}</div>
                    <div className="stat-value">{fmt.number(stats.nights)}</div>
                    <div className="stat-meta">
                        <span className="kvchip">{t('ui.guests.stats.nights_meta')}</span>
                    </div>
                </article>
                <article className="stat">
                    <div className="stat-label">{t('ui.guests.stats.booked')}</div>
                    <div className="stat-value" style={{ fontSize: 20 }}>
                        {fmt.money(stats.booked, stats.currency)}
                    </div>
                    <div className="stat-meta">
                        <span className="kvchip">{t('ui.guests.stats.booked_meta')}</span>
                    </div>
                </article>
                <article className="stat">
                    <div className="stat-label">{t('ui.guests.stats.last_stay')}</div>
                    <div className="stat-value" style={{ fontSize: 18 }}>
                        {stats.last_stay ? fmt.stayDate(stats.last_stay, { day: 'numeric', month: 'short', year: 'numeric' }) : '—'}
                    </div>
                    <div className="stat-meta">
                        <span className="kvchip">{t('ui.guests.stats.last_stay_meta')}</span>
                    </div>
                </article>
            </section>

            <div className="profile-grid-two">
                <section className="card">
                    <header className="card-head">
                        <div className="card-head-l">
                            <h2>{t('ui.guests.profile')}</h2>
                        </div>
                    </header>
                    <dl className="kv-list">
                        <div>
                            <dt>{t('ui.guests.fields.email')}</dt>
                            <dd>{guest.email ?? '—'}</dd>
                        </div>
                        <div>
                            <dt>{t('ui.guests.fields.phone')}</dt>
                            <dd className="mono">{guest.phone ?? '—'}</dd>
                        </div>
                        <div>
                            <dt>{t('ui.guests.fields.nationality')}</dt>
                            <dd>{guest.nationality_name ?? '—'}</dd>
                        </div>
                        <div>
                            <dt>{t('ui.guests.fields.date_of_birth')}</dt>
                            <dd>{guest.date_of_birth ? fmt.stayDate(guest.date_of_birth, { day: 'numeric', month: 'short', year: 'numeric' }) : '—'}</dd>
                        </div>
                        <div>
                            <dt>{t('ui.guests.fields.address')}</dt>
                            <dd>{[guest.address, guest.city, guest.country_name].filter(Boolean).join(', ') || '—'}</dd>
                        </div>
                    </dl>
                </section>

                <section className="card">
                    <header className="card-head">
                        <div className="card-head-l">
                            <h2>{t('ui.guests.documents.title')}</h2>
                            <span className="count-pill">{documents.length}</span>
                        </div>
                        {can.edit && !guest.merged_into ? (
                            <div className="card-head-r">
                                <Button variant="ghost" onClick={() => setDocumentOpen(true)}>
                                    <Plus size={14} strokeWidth={1.8} /> {t('ui.guests.documents.add')}
                                </Button>
                            </div>
                        ) : null}
                    </header>
                    <div style={{ padding: '12px 16px' }}>
                        {documents.length === 0 ? <p className="form-note">{t('ui.guests.documents.empty')}</p> : null}
                        <ul className="doc-list">
                            {documents.map((doc) => (
                                <li key={doc.id}>
                                    <div className="doc-icon">
                                        <IdCard size={16} strokeWidth={1.6} />
                                    </div>
                                    <div style={{ flex: 1, minWidth: 0 }}>
                                        <div className="doc-name">{doc.type_label}</div>
                                        <div className="doc-sub">
                                            <span className="mono">{revealed[doc.id] ?? doc.masked}</span>
                                            {doc.issuing_country ? ` · ${doc.issuing_country}` : ''}
                                            {doc.expiry_date ? ` · ${t('ui.guests.documents.expires', { date: fmt.stayDate(doc.expiry_date, { day: 'numeric', month: 'short', year: 'numeric' }) })}` : ''}
                                        </div>
                                    </div>
                                    <div className="doc-state">
                                        {doc.expired ? <span className="cell-tag tag-danger">{t('ui.guests.documents.expired')}</span> : null}
                                        {doc.verified_at ? (
                                            <span className="cell-tag tag-perm">{t('ui.guests.documents.verified')}</span>
                                        ) : can.edit ? (
                                            <button
                                                type="button"
                                                className="link-btn"
                                                onClick={() => router.patch(`/admin/guests/${guest.id}/documents/${doc.id}/verify`, {}, { preserveScroll: true })}
                                            >
                                                <BadgeCheck size={13} strokeWidth={1.8} /> {t('ui.guests.documents.verify')}
                                            </button>
                                        ) : (
                                            <span className="cell-tag tag-warn">{t('ui.guests.documents.unverified')}</span>
                                        )}
                                    </div>
                                    {can.reveal && !revealed[doc.id] ? (
                                        <button type="button" className="row-act" aria-label={t('ui.guests.documents.reveal')} title={t('ui.guests.documents.reveal')} onClick={() => reveal(doc)}>
                                            <Eye size={15} strokeWidth={1.7} />
                                        </button>
                                    ) : null}
                                </li>
                            ))}
                        </ul>
                    </div>
                </section>
            </div>

            <DataTable
                title={t('ui.guests.history')}
                columns={bookingColumns}
                rows={bookings}
                baseUrl={`/admin/guests/${guest.id}`}
                searchable={false}
                recordLabel={t('ui.bookings.record_label')}
                emptyMessage={t('ui.guests.no_bookings')}
                emptyIcon={CalendarPlus}
            />

            {duplicates.length > 0 ? (
                <section className="card" style={{ marginTop: 14 }}>
                    <header className="card-head">
                        <div className="card-head-l">
                            <h2>{t('ui.guests.duplicates.title')}</h2>
                            <span className="count-pill">{duplicates.length}</span>
                        </div>
                    </header>
                    <ul className="doc-list" style={{ padding: '12px 16px' }}>
                        {duplicates.map((duplicate) => (
                            <li key={duplicate.id}>
                                <span className="avatar">{initials(duplicate.name)}</span>
                                <div style={{ flex: 1, minWidth: 0 }}>
                                    <div className="doc-name">
                                        <Link href={`/admin/guests/${duplicate.id}`}>{duplicate.name}</Link>
                                    </div>
                                    <div className="doc-sub">{[duplicate.email, duplicate.phone].filter(Boolean).join(' · ')}</div>
                                </div>
                                <div className="doc-state chip-list">
                                    {duplicate.reasons.map((reason) => (
                                        <span key={reason} className="cell-tag tag-warn">
                                            {t(`ui.guests.duplicates.reasons.${reason}`)}
                                        </span>
                                    ))}
                                </div>
                                <ConfirmDialog
                                    title={t('ui.guests.duplicates.confirm_title')}
                                    message={t('ui.guests.duplicates.confirm_message', { name: duplicate.name, into: guest.name })}
                                    confirmLabel={t('ui.guests.duplicates.merge')}
                                    confirmVariant="primary"
                                    onConfirm={() => router.post(`/admin/guests/${guest.id}/merge`, { duplicate_id: duplicate.id }, { preserveScroll: true })}
                                    trigger={
                                        <Button variant="ghost">
                                            <GitMerge size={14} strokeWidth={1.8} /> {t('ui.guests.duplicates.merge')}
                                        </Button>
                                    }
                                />
                            </li>
                        ))}
                    </ul>
                </section>
            ) : null}

            <DocumentDialog open={documentOpen} onClose={() => setDocumentOpen(false)} guestId={guest.id} documentTypes={documentTypes} countries={countries} />
        </>
    );
}

GuestsShow.layout = (page) => <AdminLayout>{page}</AdminLayout>;
