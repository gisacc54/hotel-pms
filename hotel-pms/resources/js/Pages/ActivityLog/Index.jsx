import { Head, router, usePage } from '@inertiajs/react';
import { History } from 'lucide-react';
import DataTable from '../../Components/DataTable';
import FilterPopover from '../../Components/FilterPopover';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { buildUrl, currentPageSize } from '../../lib/usePopover';
import { useFormat } from '../../lib/useFormat';

// Values in the log are stored as they were saved: booleans, arrays (roles), times or text.
function formatValue(t, value) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? t('ui.activity.yes') : t('ui.activity.no');
    }

    if (Array.isArray(value)) {
        return value.join(', ') || '—';
    }

    if (typeof value === 'object') {
        return JSON.stringify(value);
    }

    return String(value);
}

function Changes({ entry }) {
    const t = useT();

    if (entry.changes.length === 0) {
        return <span className="dim">—</span>;
    }

    return (
        <details>
            <summary style={{ cursor: 'pointer', color: 'var(--g-700)' }}>{t.choice('ui.activity.changes_count', entry.changes.length, { count: entry.changes.length })}</summary>
            <div style={{ marginTop: 6 }}>
                {entry.changes.map((change) => (
                    <div className="audit-diff-row" key={change.field}>
                        <span className="audit-diff-label">{change.label}</span>
                        <span className="audit-diff-vals">
                            {entry.event.endsWith('.created') ? null : (
                                <>
                                    <s className="dim">{formatValue(t, change.old)}</s> →{' '}
                                </>
                            )}
                            <b>{formatValue(t, entry.event.endsWith('.deleted') ? change.old : change.new)}</b>
                        </span>
                    </div>
                ))}
            </div>
        </details>
    );
}

function DateRange({ filters }) {
    const t = useT();
    const { url } = usePage();

    const visit = (next) =>
        router.get(buildUrl('/admin/activity-log', { per_page: currentPageSize(url), ...filters, ...next, page: undefined }), {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

    return (
        <div className="daterange" role="group" aria-label={t('ui.activity.period')}>
            <input type="date" aria-label={t('ui.activity.from')} value={filters.from ?? ''} max={filters.to ?? undefined} onChange={(e) => visit({ from: e.target.value || undefined })} />
            <span className="dim">–</span>
            <input type="date" aria-label={t('ui.activity.to')} value={filters.to ?? ''} min={filters.from ?? undefined} onChange={(e) => visit({ to: e.target.value || undefined })} />
        </div>
    );
}

export default function ActivityLogIndex({ entries, filters, perPage, userOptions, eventOptions, subjectTypeOptions }) {
    const t = useT();
    const fmt = useFormat();

    const actor = (row) => {
        if (row.user) {
            return row.user.name;
        }

        return row.causer_type === 'channex' ? t('ui.activity.causer.channex') : t('ui.activity.causer.system');
    };

    const columns = [
        { key: 'created_at', label: t('ui.activity.fields.time'), render: (row) => <span className="mono">{fmt.dateTime(row.created_at)}</span> },
        { key: 'user', label: t('ui.activity.fields.user'), render: actor },
        { key: 'event', label: t('ui.activity.fields.event'), render: (row) => row.event_label },
        {
            key: 'subject',
            label: t('ui.activity.fields.subject'),
            render: (row) =>
                row.subject_type ? (
                    <div className="id-cell-text">
                        <div className="id-cell-name">{row.subject_label ?? '—'}</div>
                        <div className="id-cell-sub">{row.subject_type_label}</div>
                    </div>
                ) : (
                    '—'
                ),
        },
        { key: 'changes', label: t('ui.activity.fields.changes'), render: (row) => <Changes entry={row} /> },
    ];

    const filterFields = [
        { name: 'user_id', label: t('ui.activity.fields.user'), placeholder: t('ui.activity.filters.any_user'), options: userOptions },
        { name: 'event', label: t('ui.activity.fields.event'), placeholder: t('ui.activity.filters.any_event'), options: eventOptions },
        { name: 'subject_type', label: t('ui.activity.fields.subject_type'), placeholder: t('ui.activity.filters.any_subject'), options: subjectTypeOptions },
    ];

    return (
        <>
            <Head title={t('ui.activity.title')} />
            <PageHeader
                title={t('ui.activity.title')}
                eyebrow={t.choice('ui.activity.count', entries.total, { count: fmt.number(entries.total) })}
                subtitle={t('ui.activity.subtitle')}
            />
            <DataTable
                title={t('ui.activity.table_title')}
                columns={columns}
                rows={entries.data}
                paginator={entries}
                baseUrl="/admin/activity-log"
                query={filters}
                perPage={perPage}
                searchPlaceholder={t('ui.activity.search')}
                recordLabel={t('ui.activity.record_label')}
                emptyMessage={t('ui.activity.empty')}
                emptyIcon={History}
                filterControl={
                    <>
                        <DateRange filters={filters} />
                        <FilterPopover baseUrl="/admin/activity-log" values={filters} fields={filterFields} />
                    </>
                }
            />
        </>
    );
}

ActivityLogIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
