import { cloneElement, useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useT } from '../lib/i18n';
import Button from './Button';

/**
 * Confirm dialog. Pass a `trigger` element (gets an onClick), or control it with
 * open/onOpenChange. Rendered in a portal so it never sits inside a <form>; focus
 * moves to Cancel on open and returns to the trigger on close.
 */
export default function ConfirmDialog({
    trigger,
    title,
    message,
    confirmLabel,
    confirmVariant = 'danger',
    onConfirm,
    open: controlledOpen,
    onOpenChange,
}) {
    const t = useT();
    const isControlled = controlledOpen !== undefined;
    const [internalOpen, setInternalOpen] = useState(false);
    const open = isControlled ? controlledOpen : internalOpen;
    const titleId = useId();
    const messageId = useId();
    const cancelRef = useRef(null);
    const returnFocusRef = useRef(null);

    const setOpen = (v) => {
        if (isControlled) {
            onOpenChange?.(v);
        } else {
            setInternalOpen(v);
        }
    };

    useEffect(() => {
        if (!open) {
            return;
        }

        returnFocusRef.current = document.activeElement;
        cancelRef.current?.focus();

        const onKey = (e) => {
            if (e.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('keydown', onKey);
            returnFocusRef.current?.focus?.();
        };
    }, [open]);

    const triggerEl = trigger
        ? cloneElement(trigger, {
              onClick: (e) => {
                  trigger.props.onClick?.(e);
                  setOpen(true);
              },
          })
        : null;

    return (
        <>
            {triggerEl}
            {open
                ? createPortal(
                      <div className="kf-modal-backdrop" onMouseDown={() => setOpen(false)}>
                          <div
                              className="kf-modal"
                              role="dialog"
                              aria-modal="true"
                              aria-labelledby={titleId}
                              aria-describedby={messageId}
                              onMouseDown={(e) => e.stopPropagation()}
                          >
                              <div className="kf-modal-body">
                                  <p className="kf-modal-title" id={titleId}>
                                      {title ?? t('ui.confirm.title')}
                                  </p>
                                  <p className="kf-modal-msg" id={messageId}>
                                      {message ?? t('ui.confirm.message')}
                                  </p>
                              </div>
                              <div className="kf-modal-foot">
                                  <Button variant="ghost" ref={cancelRef} onClick={() => setOpen(false)}>
                                      {t('ui.actions.cancel')}
                                  </Button>
                                  <Button
                                      variant={confirmVariant}
                                      onClick={() => {
                                          setOpen(false);
                                          onConfirm?.();
                                      }}
                                  >
                                      {confirmLabel ?? t('ui.actions.confirm')}
                                  </Button>
                              </div>
                          </div>
                      </div>,
                      document.body,
                  )
                : null}
        </>
    );
}
