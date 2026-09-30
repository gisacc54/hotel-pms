import { router, usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useT } from '../lib/i18n';
import { buildUrl, currentPageSize } from '../lib/usePopover';

/**
 * Always-visible filter controls plus a chip per applied filter.
 *
 * The alternative to DataTable's `filterControl` popover: use it where filtering
 * is the main gesture rather than an occasional refinement, because a filter
 * hidden behind a button is a filter nobody uses.
 *
 * `fields`: [{ name, label, placeholder?, options: [{value, label}] }]
 * `query`:  the page's current query object (the source of truth for what is on)
 */
export default function FilterBar({ fields, query = {}, baseUrl }) {
    const t = useT();
    const { url } = usePage();
    // The current page size rides along, or filtering would reset the table to its default size.
    const visit = (params) =>
        router.get(
            buildUrl(baseUrl, { per_page: currentPageSize(url), ...query, ...params, page: undefined }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );

    // A chip per applied filter, built from the same `fields` the controls are
    // built from, so the two can never disagree about what is narrowing the table.
    const chips = fields
        .filter((field) => (query[field.name] ?? '') !== '')
        .map((field) => ({
            name: field.name,
            label: field.label,
            text: field.options.find((o) => String(o.value) === String(query[field.name]))?.label ?? query[field.name],
        }));

    return (
        <div className="kf-filterbar">
            <div className="kf-filterbar-row">
                {fields.map((field) => (
                    <label className="kf-filterfield" key={field.name}>
                        <span className="kf-filterfield-label">{field.label}</span>
                        <select value={query[field.name] ?? ''} onChange={(e) => visit({ [field.name]: e.target.value || undefined })}>
                            <option value="">{field.placeholder ?? t('ui.filter.any')}</option>
                            {field.options.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </label>
                ))}
            </div>

            {chips.length ? (
                <div className="kf-chips">
                    <span className="kf-chips-label">{t('ui.filter.filtered_by')}</span>
                    {chips.map((chip) => (
                        <button
                            key={chip.name}
                            type="button"
                            className="kf-chip"
                            title={t('ui.filter.remove', { label: chip.label })}
                            aria-label={t('ui.filter.remove', { label: chip.label })}
                            onClick={() => visit({ [chip.name]: undefined })}
                        >
                            <span className="kf-chip-k">{chip.label}</span>
                            <span className="kf-chip-v">{chip.text}</span>
                            <X size={12} strokeWidth={2} />
                        </button>
                    ))}
                    <button
                        type="button"
                        className="link-btn kf-chips-clear"
                        onClick={() => visit(Object.fromEntries(fields.map((f) => [f.name, undefined])))}
                    >
                        {t('ui.filter.clear_all')}
                    </button>
                </div>
            ) : null}
        </div>
    );
}
