import { useId } from 'react';
import { useT } from '../lib/i18n';

/**
 * Field label + control + hint/error (`.field` markup).
 * The design styles bare `.field > input` / `.field > select` / `textarea`,
 * so controls are rendered as plain elements (direct children of `.field`).
 *
 * Pass children as a function `(id, aria) => <input id={id} {...aria} />` to link
 * the label, and the hint/error text, to the control.
 */
export function Field({ label, error, hint, required, full, children }) {
    const id = useId();
    const t = useT();
    const renderProp = typeof children === 'function';
    const noteId = `${id}-note`;
    const hasNote = Boolean(error || hint);
    const aria = {
        'aria-invalid': error ? true : undefined,
        'aria-describedby': hasNote ? noteId : undefined,
    };

    return (
        <div className={`field${full ? ' field-full' : ''}`}>
            {label ? (
                <label htmlFor={renderProp ? id : undefined}>
                    {label}
                    {required ? (
                        <span className="req" aria-label={t('ui.form.required', {}, 'Required')} title={t('ui.form.required', {}, 'Required')}>
                            *
                        </span>
                    ) : null}
                </label>
            ) : null}
            {renderProp ? children(id, aria) : children}
            {hint && !error ? (
                <span className="hint" id={noteId}>
                    {hint}
                </span>
            ) : null}
            {error ? (
                <span className="hint" id={noteId} role="alert" style={{ color: 'var(--rose)' }}>
                    {error}
                </span>
            ) : null}
        </div>
    );
}

/** On/off switch styled with `.kf-switch`. */
export function Switch({ checked, onChange, id }) {
    return (
        <button
            id={id}
            type="button"
            role="switch"
            aria-checked={checked}
            className={`kf-switch${checked ? ' is-on' : ''}`}
            onClick={() => onChange(!checked)}
        >
            <span className="kf-switch-knob" />
        </button>
    );
}
