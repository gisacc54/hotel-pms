import { Link, router } from '@inertiajs/react';
import { ChevronDown, ChevronUp, Inbox, Search } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import Button from './Button';
import ConfirmDialog from './ConfirmDialog';
import PageSize, { PageSizeCapNote, isCapped } from './PageSize';
import { useT } from '../lib/i18n';
import { useFormat } from '../lib/useFormat';
import { buildUrl } from '../lib/usePopover';

/**
 * A cell's classes: the alignment/mono treatment the column asks for, plus any
 * `className` it carries of its own (used to rule a line where a wide table
 * changes subject). Headings never take `mono` — only the values do.
 */
function cellClass(column, isHeading) {
    const align = column.align === 'right' ? 'num' : !isHeading && column.mono ? 'mono' : null;

    return [align, column.className].filter(Boolean).join(' ') || undefined;
}

/**
 * The part of the query that defines WHICH rows match. The page number, the
 * sort and the page SIZE are excluded on purpose: turning a page, re-ordering
 * or widening the window does not change the set, so an "all matching"
 * selection survives all three. Searching or filtering redefines the set, so it
 * drops the selection.
 */
function filterSignature(query, pageSizeKey = 'per_page') {
    return JSON.stringify(
        Object.entries(query)
            .filter(
                ([key, value]) =>
                    !['page', 'sort', 'dir', pageSizeKey].includes(key) && value !== undefined && value !== null && value !== '',
            )
            .sort(([a], [b]) => a.localeCompare(b)),
    );
}

/**
 * POST a plain form so the browser treats the response as a download. Nested
 * values are flattened to `key[sub]` so PHP rebuilds the same array Inertia
 * would have sent as JSON.
 */
function submitDownloadForm(url, body) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = url;
    form.style.display = 'none';

    const append = (name, value) => {
        if (value === undefined || value === null) {
            return;
        }

        if (Array.isArray(value)) {
            value.forEach((item) => append(`${name}[]`, item));

            return;
        }

        if (typeof value === 'object') {
            Object.entries(value).forEach(([key, item]) => append(`${name}[${key}]`, item));

            return;
        }

        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value === true ? '1' : value === false ? '0' : value;
        form.appendChild(input);
    };

    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (token) {
        append('_token', token);
    }

    Object.entries(body).forEach(([key, value]) => append(key, value));

    document.body.appendChild(form);
    form.submit();
    form.remove();
}

/**
 * `bulkDeleteUrl` / `bulkRestoreUrl` were the only two bulk actions this table
 * could do; they are now sugar for a `bulkActions` entry so one renderer serves
 * both. Their label, variant, payload and confirm wording are reproduced
 * exactly — note neither sets `confirmVariant`, so ConfirmDialog keeps its own
 * 'danger' default and the existing buttons do not silently change colour.
 */
function normalizeBulkActions({ bulkActions, bulkDeleteUrl, bulkDeleteMessage, bulkRestoreUrl, bulkRestoreMessage }, t) {
    const actions = [...bulkActions];

    if (bulkRestoreUrl) {
        actions.push({
            key: '__restore',
            url: bulkRestoreUrl,
            label: (count) => t('ui.table.bulk_restore', { count }),
            variant: 'ghost',
            message: bulkRestoreMessage,
            confirmLabel: t('ui.actions.yes_restore'),
            // bulkRestore endpoints still only understand `ids`.
            selectAll: false,
        });
    }

    if (bulkDeleteUrl) {
        actions.push({
            key: '__delete',
            url: bulkDeleteUrl,
            label: (count) => t('ui.table.bulk_delete', { count }),
            variant: 'danger',
            message: bulkDeleteMessage,
            confirmLabel: t('ui.actions.yes_delete'),
        });
    }

    return actions;
}

export default function DataTable({
    columns,
    rows,
    paginator,
    baseUrl,
    query = {},
    searchable = true,
    searchPlaceholder,
    title,
    filterControl = null,
    selectable = false,
    bulkDeleteUrl,
    bulkDeleteMessage,
    bulkRestoreUrl,
    bulkRestoreMessage,
    bulkActions = [],
    /**
     * Opt in to "select all N matching this filter, across pages". Every bulk
     * action on the table then becomes able to post {select_all, filters}
     * instead of ids, so a page opting in must first make sure EVERY endpoint
     * it points at understands that shape (or fence the laggards off with
     * `selectAll: false`).
     */
    selectAllMatching = false,
    recordLabel,
    /**
     * The rows-per-page bag from App\Support\PerPage::control(). Null — the
     * default — renders no control at all, so a table whose controller has not
     * been taught the parameter cannot show a selector that does nothing.
     */
    perPage = null,
    rowActions,
    emptyMessage,
    emptyIcon: EmptyIcon = Inbox,
}) {
    const t = useT();
    const fmt = useFormat();
    const labels = {
        searchPlaceholder: searchPlaceholder ?? t('ui.table.search'),
        title: title ?? t('ui.table.title'),
        recordLabel: recordLabel ?? t('ui.table.records'),
        emptyMessage: emptyMessage ?? t('ui.table.empty'),
        bulkDeleteMessage: bulkDeleteMessage ?? t('ui.table.bulk_delete_message'),
        bulkRestoreMessage: bulkRestoreMessage ?? t('ui.table.bulk_restore_message'),
    };
    const [search, setSearch] = useState(query.search ?? '');
    const [selected, setSelected] = useState([]);
    // "Every row the current filter matches", not just this page. Kept apart
    // from `selected` because the other pages' ids were never sent to the
    // browser — the server re-resolves them from the filters instead.
    const [allMatching, setAllMatching] = useState(false);
    const debounceRef = useRef();

    const pageSizeKey = perPage?.key ?? 'per_page';
    const rowIds = useMemo(() => rows.map((row) => row.id).join(','), [rows]);
    const filterKey = useMemo(() => filterSignature(query, pageSizeKey), [query, pageSizeKey]);

    useEffect(() => {
        setSelected([]);
    }, [rowIds]);

    useEffect(() => {
        setAllMatching(false);
    }, [filterKey]);

    // A keystroke just before navigating away must not fire a visit back to this table.
    useEffect(() => () => clearTimeout(debounceRef.current), []);

    /**
     * The chosen page size, as a URL parameter — empty when the table is at its
     * own default, so a default page keeps a clean URL.
     *
     * This table builds EVERY url it emits from `query`, and the size lives in
     * its own prop rather than in the server's filter bag, so without folding it
     * back in here one page click or keystroke would drop it.
     */
    const sizeParam = perPage && perPage.value !== String(perPage.default) ? { [pageSizeKey]: perPage.value } : {};

    const visit = (params) => {
        router.get(
            buildUrl(baseUrl, { ...query, ...sizeParam, ...params }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const onSearchChange = (value) => {
        setSearch(value);
        clearTimeout(debounceRef.current);
        debounceRef.current = setTimeout(() => visit({ search: value || undefined, page: undefined }), 350);
    };

    const toggleSort = (key) => {
        const dir = query.sort === key && query.dir === 'asc' ? 'desc' : 'asc';
        visit({ sort: key, dir, page: undefined });
    };

    const actions = normalizeBulkActions(
        {
            bulkActions,
            bulkDeleteUrl,
            bulkDeleteMessage: labels.bulkDeleteMessage,
            bulkRestoreUrl,
            bulkRestoreMessage: labels.bulkRestoreMessage,
        },
        t,
    );

    const total = paginator?.total ?? rows.length;
    // In all-matching mode every visible row is selected by definition.
    const pageSelected = allMatching ? rows.map((row) => row.id) : selected;
    const allSelected = rows.length > 0 && pageSelected.length === rows.length;
    const hasSelection = allMatching || selected.length > 0;

    // The banner only earns its place once a page sweep has happened and there
    // is genuinely more behind it.
    const showAllMatchingBanner =
        selectable && selectAllMatching && paginator && total > rows.length && (allMatching || allSelected);

    const colCount = columns.length + (selectable ? 1 : 0) + (rowActions ? 1 : 0);

    const clearSelection = () => {
        setSelected([]);
        setAllMatching(false);
    };

    // Touching one row while "all matching" is on drops back to an explicit,
    // page-sized selection: there is no exclusion list, so "all of them except
    // this one" would be a claim the submit could not honour.
    const toggleRow = (id, checked) => {
        if (allMatching) {
            setAllMatching(false);
            setSelected(checked ? rows.map((r) => r.id) : rows.map((r) => r.id).filter((rowId) => rowId !== id));

            return;
        }

        setSelected((prev) => (checked ? [...prev, id] : prev.filter((rowId) => rowId !== id)));
    };

    /**
     * The selected ids an action would act on. `eligible` is a courtesy — it
     * keeps a button from offering to do nothing — never a permission: the
     * server applies the same rule, and must, because an all-matching request
     * carries no ids for it to check.
     */
    const eligibleIds = (action) =>
        action.eligible ? selected.filter((id) => rows.some((row) => row.id === id && action.eligible(row))) : selected;

    /**
     * How many rows an action would actually touch.
     *
     * Armed, the page cannot see the other pages' rows, so an action with an
     * eligibility rule cannot count them here — it must be TOLD, via
     * `matchingCount` from the server. Falling back to `total` would put the
     * size of the whole filter on a button that only acts on part of it, which
     * is the exact lie this table exists to stop telling. Returns null when
     * there is no truthful number to show, and the action is then withheld.
     */
    const actionCount = (action) => {
        if (!allMatching) {
            return eligibleIds(action).length;
        }

        return action.eligible ? (action.matchingCount ?? null) : total;
    };

    // The filters the server re-runs for an all-matching selection. The page and
    // the page size are dropped on purpose: the selection is the whole set, not
    // a slice of it, so neither the offset nor the window means anything here.
    const selectionFilters = Object.fromEntries(
        Object.entries(query).filter(
            ([key, value]) => !['page', pageSizeKey].includes(key) && value !== undefined && value !== null && value !== '',
        ),
    );

    // Back to the table's own size means NO parameter, so a default page has the
    // same clean URL as a fresh visit. Always page 1: page 7 of 15-a-page is not
    // page 7 of 50.
    const changePageSize = (value) => {
        visit({ [pageSizeKey]: value === String(perPage.default) ? undefined : value, page: undefined });
    };

    const runAction = (action) => {
        const body = allMatching
            ? { select_all: true, filters: selectionFilters, ...(action.payload ?? {}) }
            : { ids: eligibleIds(action), ...(action.payload ?? {}) };

        // A file download cannot go through Inertia — it expects a page response
        // and would swallow the attachment. Post a real form so the browser
        // handles the file, and leave the selection alone (nothing changed).
        if (action.download) {
            submitDownloadForm(action.url, body);

            return;
        }

        router.post(action.url, body, { preserveScroll: true, onSuccess: clearSelection });
    };

    const from = paginator ? (paginator.current_page - 1) * paginator.per_page + (rows.length ? 1 : 0) : 0;
    const to = paginator ? from + rows.length - (rows.length ? 1 : 0) : 0;

    return (
        <section className="card table-card">
            <header className="card-head">
                <div className="card-head-l">
                    <h2>{labels.title}</h2>
                    {paginator ? <span className="count-pill">{fmt.number(paginator.total)}</span> : null}
                </div>
                <div className="card-head-r">
                    {selectable && hasSelection
                        ? actions.map((action) => {
                              // An action that cannot express "all matching" is
                              // hidden rather than silently narrowed to a page.
                              if (allMatching && action.selectAll === false) {
                                  return null;
                              }

                              const count = actionCount(action);

                              // 0 = nothing to do; null = no honest count to
                              // show while armed (see actionCount).
                              if (count === 0 || count === null) {
                                  return null;
                              }

                              const Icon = action.icon;
                              const text = typeof action.label === 'function' ? action.label(count) : action.label;
                              const message = typeof action.message === 'function' ? action.message(count) : action.message;

                              return (
                                  <ConfirmDialog
                                      key={action.key ?? action.url}
                                      title={action.title}
                                      trigger={
                                          <Button variant={action.variant ?? 'ghost'} style={{ height: 32, padding: '0 12px', fontSize: 12.5 }}>
                                              {Icon ? <Icon size={14} strokeWidth={1.8} /> : null}
                                              {text}
                                          </Button>
                                      }
                                      message={message}
                                      confirmLabel={action.confirmLabel}
                                      confirmVariant={action.confirmVariant}
                                      onConfirm={() => runAction(action)}
                                  />
                              );
                          })
                        : null}
                    {searchable ? (
                        <div className="search search-table">
                            <Search size={14} strokeWidth={1.7} />
                            <input
                                value={search}
                                onChange={(e) => onSearchChange(e.target.value)}
                                placeholder={labels.searchPlaceholder}
                                aria-label={labels.searchPlaceholder}
                            />
                        </div>
                    ) : null}
                    {filterControl}
                </div>
            </header>

            {showAllMatchingBanner ? (
                <div className="kf-bulkbar" role="status">
                    {allMatching ? (
                        <>
                            <span>
                                {t.rich('ui.table.all_matching_selected', { count: <b>{fmt.number(total)}</b>, label: labels.recordLabel })}
                            </span>
                            <button type="button" className="link-btn" onClick={clearSelection}>
                                {t('ui.table.clear_selection')}
                            </button>
                        </>
                    ) : (
                        <>
                            <span>
                                {t.rich('ui.table.page_selected', { count: <b>{fmt.number(rows.length)}</b>, label: labels.recordLabel })}
                            </span>
                            <button type="button" className="link-btn" onClick={() => setAllMatching(true)}>
                                {t('ui.table.select_all_matching', { count: fmt.number(total), label: labels.recordLabel })}
                            </button>
                        </>
                    )}
                </div>
            ) : null}

            <div className="table-wrap">
                {/* data-selectable opts the table out of the mobile sticky first
                    column — pinning the checkbox column would be useless. */}
                <table className="data" data-selectable={selectable ? '' : undefined}>
                    <thead>
                        <tr>
                            {selectable ? (
                                <th style={{ width: 36 }}>
                                    <input
                                        type="checkbox"
                                        aria-label={t('ui.table.select_all')}
                                        checked={allSelected}
                                        ref={(el) => {
                                            if (el) {
                                                el.indeterminate = pageSelected.length > 0 && !allSelected;
                                            }
                                        }}
                                        onChange={(e) => {
                                            setAllMatching(false);
                                            setSelected(e.target.checked ? rows.map((r) => r.id) : []);
                                        }}
                                    />
                                </th>
                            ) : null}
                            {columns.map((column) => (
                                <th
                                    key={column.key}
                                    className={cellClass(column, true)}
                                    aria-sort={
                                        column.sortable && query.sort === column.key
                                            ? query.dir === 'desc'
                                                ? 'descending'
                                                : 'ascending'
                                            : undefined
                                    }
                                >
                                    {column.sortable ? (
                                        <button
                                            type="button"
                                            onClick={() => toggleSort(column.key)}
                                            style={{
                                                display: 'inline-flex',
                                                alignItems: 'center',
                                                gap: 4,
                                                border: 0,
                                                background: 'transparent',
                                                padding: 0,
                                                font: 'inherit',
                                                letterSpacing: 'inherit',
                                                textTransform: 'inherit',
                                                color: 'inherit',
                                                cursor: 'pointer',
                                            }}
                                        >
                                            {column.label}
                                            {query.sort === column.key ? (
                                                query.dir === 'desc' ? <ChevronDown size={12} /> : <ChevronUp size={12} />
                                            ) : null}
                                        </button>
                                    ) : (
                                        column.label
                                    )}
                                </th>
                            ))}
                            {rowActions ? <th className="th-actions" /> : null}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 ? (
                            <tr>
                                <td colSpan={colCount} style={{ padding: 0 }}>
                                    <div className="empty">
                                        <EmptyIcon size={20} strokeWidth={1.6} />
                                        <span>{labels.emptyMessage}</span>
                                    </div>
                                </td>
                            </tr>
                        ) : (
                            rows.map((row) => (
                                <tr key={row.id}>
                                    {selectable ? (
                                        <td onClick={(e) => e.stopPropagation()}>
                                            <input
                                                type="checkbox"
                                                aria-label={t('ui.table.select_row')}
                                                checked={pageSelected.includes(row.id)}
                                                onChange={(e) => toggleRow(row.id, e.target.checked)}
                                            />
                                        </td>
                                    ) : null}
                                    {columns.map((column) => (
                                        <td key={column.key} className={cellClass(column, false)}>
                                            {column.render ? column.render(row) : (row[column.key] ?? '—')}
                                        </td>
                                    ))}
                                    {rowActions ? (
                                        <td className="actions">
                                            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 2 }}>{rowActions(row)}</div>
                                        </td>
                                    ) : null}
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>

            {paginator ? (
                <footer className="card-foot">
                    <div className="foot-l">
                        {t.rich('ui.table.showing', {
                            from: <b>{fmt.number(from)}</b>,
                            to: <b>{fmt.number(to)}</b>,
                            total: <b>{fmt.number(paginator.total)}</b>,
                        })}
                        {isCapped(perPage, paginator) ? <PageSizeCapNote control={perPage} paginator={paginator} /> : null}
                    </div>
                    <div className="foot-r">
                        {perPage ? <PageSize control={perPage} onChange={changePageSize} /> : null}
                        <div className="pager">
                            <Link
                                as="button"
                                className="pg-btn"
                                disabled={paginator.current_page === 1}
                                href={buildUrl(baseUrl, { ...query, ...sizeParam, page: 1 })}
                                preserveScroll
                                aria-label={t('ui.pager.first')}
                            >
                                «
                            </Link>
                            <Link
                                as="button"
                                className="pg-btn"
                                disabled={paginator.current_page === 1}
                                href={buildUrl(baseUrl, { ...query, ...sizeParam, page: Math.max(1, paginator.current_page - 1) })}
                                preserveScroll
                                aria-label={t('ui.pager.previous')}
                            >
                                ‹
                            </Link>
                            <span className="pg-now">
                                {t('ui.pager.page_of', { page: fmt.number(paginator.current_page), last: fmt.number(paginator.last_page) })}
                            </span>
                            <Link
                                as="button"
                                className="pg-btn"
                                disabled={paginator.current_page === paginator.last_page}
                                href={buildUrl(baseUrl, { ...query, ...sizeParam, page: Math.min(paginator.last_page, paginator.current_page + 1) })}
                                preserveScroll
                                aria-label={t('ui.pager.next')}
                            >
                                ›
                            </Link>
                            <Link
                                as="button"
                                className="pg-btn"
                                disabled={paginator.current_page === paginator.last_page}
                                href={buildUrl(baseUrl, { ...query, ...sizeParam, page: paginator.last_page })}
                                preserveScroll
                                aria-label={t('ui.pager.last')}
                            >
                                »
                            </Link>
                        </div>
                    </div>
                </footer>
            ) : null}
        </section>
    );
}
