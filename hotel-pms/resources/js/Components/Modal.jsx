import { useEffect, useId, useRef } from 'react';
import { createPortal } from 'react-dom';

/**
 * A dialog (`.kf-modal` markup, like ConfirmDialog) for forms: Escape and the backdrop close it,
 * focus moves to the first field and returns to where it was. `wide` gives room for tables.
 */
export default function Modal({ open, onClose, title, description, children, footer, wide = false }) {
    const titleId = useId();
    const panelRef = useRef(null);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const returnTo = document.activeElement;
        panelRef.current?.querySelector('input, select, textarea, button')?.focus();

        const onKey = (e) => {
            if (e.key === 'Escape') {
                onClose();
            }
        };

        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('keydown', onKey);
            returnTo?.focus?.();
        };
    }, [open]);

    if (!open) {
        return null;
    }

    return createPortal(
        <div className="kf-modal-backdrop" onMouseDown={onClose}>
            <div
                ref={panelRef}
                className={`kf-modal${wide ? ' is-wide' : ''}`}
                role="dialog"
                aria-modal="true"
                aria-labelledby={titleId}
                onMouseDown={(e) => e.stopPropagation()}
            >
                <div className="kf-modal-body">
                    <p className="kf-modal-title" id={titleId}>
                        {title}
                    </p>
                    {description ? <p className="kf-modal-msg">{description}</p> : null}
                    <div className="modal-content">{children}</div>
                </div>
                {footer ? <div className="kf-modal-foot">{footer}</div> : null}
            </div>
        </div>,
        document.body,
    );
}
