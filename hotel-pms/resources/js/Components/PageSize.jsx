import { useId } from 'react';
import { useT } from '../lib/i18n';
import { useFormat } from '../lib/useFormat';

/**
 * Rows-per-page control for a table footer — `.card-foot > .foot-r`, beside the
 * pager. The `.page-size` styling already exists in admin.css, including the
 * mobile stack and the 16px rule that stops iOS zooming on focus, so this
 * renders a bare label + select and adds no CSS.
 *
 * Deliberately dumb: it reports the chosen value and the caller decides what a
 * visit means (DataTable uses a replace-visit).
 *
 * `control` is the bag App\Support\PerPage::control() returns:
 *   { key, value, size, default, cap, options: [{value, label}] }
 */
export default function PageSize({ control, onChange }) {
    const id = useId();
    const t = useT();

    return (
        <div className="page-size">
            <label htmlFor={id}>{t('ui.pager.rows')}</label>
            <select id={id} value={control.value} onChange={(event) => onChange(event.target.value)}>
                {control.options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

/**
 * Whether "All" was chosen and the table is big enough that it still had to
 * page. Only then is there anything to explain — pick All on a short list and
 * nothing was withheld.
 */
export function isCapped(control, paginator) {
    return Boolean(control) && control.value === 'all' && Boolean(paginator) && paginator.last_page > 1;
}

/**
 * Says what "All" actually did. Nothing is unreachable — "All" is a capped page
 * size, not a limit, so the pager still reaches the rest — and the wording has
 * to say that rather than implying the list was cut short.
 */
export function PageSizeCapNote({ control, paginator }) {
    const t = useT();
    const fmt = useFormat();
    const rest = Math.max(paginator.total - control.cap, 0);

    return (
        <span className="hint" style={{ display: 'block', marginTop: 2 }}>
            {t.rich('ui.pager.cap_note', { cap: <b>{fmt.number(Number(control.cap))}</b>, rest: <b>{fmt.number(rest)}</b> })}
        </span>
    );
}
