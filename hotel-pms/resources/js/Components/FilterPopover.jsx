import { router, usePage } from '@inertiajs/react';
import { ChevronDown, Funnel } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useT } from '../lib/i18n';
import { buildUrl, currentPageSize, useAnchoredPopover } from '../lib/usePopover';

/**
 * Filter button + dropdown popover (`.filter-btn` + `.pop.pop-filter`).
 * `fields` is [{ name, label, placeholder, options:[{value,label}] }].
 * Applies via Inertia query-string visit, preserving search, sort and page size.
 *
 * `pageParam` optionally names a custom paginator page param to reset on apply
 * (in addition to the default `page`) — for pages that host several named paginators.
 */
export default function FilterPopover({ baseUrl, fields, values = {}, title, pageParam }) {
    const t = useT();
    const { url } = usePage();
    const heading = title ?? t('ui.filter.title');
    const { open, setOpen, ref, triggerRef, panelRef, panelStyle } = useAnchoredPopover('right');
    const [draft, setDraft] = useState({});

    const activeCount = fields.filter((f) => values[f.name]).length;

    // Reset the draft from the applied values whenever the popover opens.
    useEffect(() => {
        if (open) {
            setDraft(Object.fromEntries(fields.map((f) => [f.name, values[f.name] ?? ''])));
        }
    }, [open]);

    const visit = (next) => {
        const reset = pageParam ? { page: undefined, [pageParam]: undefined } : { page: undefined };
        router.get(buildUrl(baseUrl, { per_page: currentPageSize(url), ...values, ...next, ...reset }), {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
        setOpen(false);
    };

    const apply = () => visit(Object.fromEntries(fields.map((f) => [f.name, draft[f.name] || undefined])));
    const clearAll = () => visit(Object.fromEntries(fields.map((f) => [f.name, undefined])));

    return (
        <div className="pop-host" ref={ref}>
            <button
                ref={triggerRef}
                type="button"
                className={`filter-btn${open ? ' is-open' : ''}${activeCount > 0 ? ' has-filters' : ''}`}
                aria-expanded={open}
                onClick={() => setOpen((v) => !v)}
            >
                <Funnel size={14} strokeWidth={1.7} />
                {heading}
                <span className="filter-btn-count">{activeCount}</span>
            </button>
            {open ? (
                <div className="pop pop-filter" ref={panelRef} style={panelStyle}>
                    <header className="pop-head">
                        <h3>{heading}</h3>
                    </header>
                    <div className="pop-body">
                        {fields.map((field) => (
                            <div className="field" key={field.name}>
                                <label>{field.label}</label>
                                <div className="select">
                                    <select
                                        value={draft[field.name] ?? ''}
                                        onChange={(e) => setDraft((d) => ({ ...d, [field.name]: e.target.value }))}
                                    >
                                        <option value="">{field.placeholder ?? t('ui.filter.any')}</option>
                                        {field.options.map((opt) => (
                                            <option key={opt.value} value={opt.value}>
                                                {opt.label}
                                            </option>
                                        ))}
                                    </select>
                                    <ChevronDown size={12} strokeWidth={1.8} />
                                </div>
                            </div>
                        ))}
                    </div>
                    <footer className="pop-foot">
                        <button type="button" className="link-btn" onClick={clearAll}>
                            {t('ui.filter.clear_all')}
                        </button>
                        <div style={{ display: 'flex', gap: 8 }}>
                            <button
                                type="button"
                                className="btn btn-ghost"
                                style={{ height: 32, padding: '0 14px', fontSize: 12.5 }}
                                onClick={() => setOpen(false)}
                            >
                                {t('ui.actions.cancel')}
                            </button>
                            <button
                                type="button"
                                className="btn btn-primary"
                                style={{ height: 32, padding: '0 14px', fontSize: 12.5 }}
                                onClick={apply}
                            >
                                {t('ui.filter.apply')}
                            </button>
                        </div>
                    </footer>
                </div>
            ) : null}
        </div>
    );
}
