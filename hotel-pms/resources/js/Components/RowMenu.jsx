import { Link } from '@inertiajs/react';
import { EllipsisVertical } from 'lucide-react';
import { useState } from 'react';
import { useT } from '../lib/i18n';
import { useAnchoredPopover } from '../lib/usePopover';
import ConfirmDialog from './ConfirmDialog';

/**
 * Table row actions as a 3-dot dropdown menu (`.row-act` + `.row-menu`)
 * with an optional header (`title` + `subtitle`) and a separator that segments
 * destructive actions from the rest.
 *
 * `items`: [{ key?, label, icon, href?, external?, onClick?, danger?, confirm?: {title,message,confirmLabel,confirmVariant?}, onConfirm? }]
 * (`external` opens a non-Inertia page, such as a printable one, in a new tab).
 * The menu is fixed-positioned so it escapes the table card's overflow.
 */
export default function RowMenu({ items, title, subtitle }) {
    const t = useT();
    const { open, setOpen, ref, triggerRef, panelRef, panelStyle } = useAnchoredPopover('right');
    const [confirming, setConfirming] = useState(null);

    const firstDangerIndex = items.findIndex((item) => item.danger);

    return (
        <div className="pop-host" ref={ref} style={{ display: 'inline-flex' }}>
            <button
                ref={triggerRef}
                className="row-act"
                type="button"
                aria-label={t('ui.table.actions')}
                aria-haspopup="menu"
                aria-expanded={open}
                onClick={() => setOpen((v) => !v)}
            >
                <EllipsisVertical size={15} strokeWidth={1.9} />
            </button>
            {open ? (
                <div className="row-menu" role="menu" ref={panelRef} style={panelStyle}>
                    {title ? (
                        <div className="row-menu-head">
                            <div className="row-menu-title">{title}</div>
                            {subtitle ? <div className="row-menu-sub">{subtitle}</div> : null}
                        </div>
                    ) : null}
                    {items.map((item, index) => {
                        const Icon = item.icon;
                        const key = item.key ?? `${index}-${item.label}`;
                        const sep =
                            firstDangerIndex > 0 && index === firstDangerIndex ? (
                                <div className="row-menu-sep" role="separator" key={`sep-${key}`} />
                            ) : null;

                        const node = item.href && item.external ? (
                            <a key={key} href={item.href} target="_blank" rel="noopener" role="menuitem" onClick={() => setOpen(false)}>
                                {Icon ? <Icon size={15} strokeWidth={1.8} /> : null}
                                {item.label}
                            </a>
                        ) : item.href ? (
                            <Link
                                key={key}
                                href={item.href}
                                role="menuitem"
                                className={item.danger ? 'is-danger' : undefined}
                                onClick={() => setOpen(false)}
                            >
                                {Icon ? <Icon size={15} strokeWidth={1.8} /> : null}
                                {item.label}
                            </Link>
                        ) : (
                            <button
                                key={key}
                                type="button"
                                role="menuitem"
                                className={item.danger ? 'is-danger' : undefined}
                                onClick={() => {
                                    setOpen(false);

                                    if (item.confirm) {
                                        setConfirming(item);
                                    } else {
                                        item.onClick?.();
                                    }
                                }}
                            >
                                {Icon ? <Icon size={15} strokeWidth={1.8} /> : null}
                                {item.label}
                            </button>
                        );

                        return sep ? [sep, node] : node;
                    })}
                </div>
            ) : null}
            {confirming ? (
                <ConfirmDialog
                    open
                    onOpenChange={(o) => !o && setConfirming(null)}
                    title={confirming.confirm.title}
                    message={confirming.confirm.message}
                    confirmLabel={confirming.confirm.confirmLabel ?? t('ui.actions.confirm')}
                    confirmVariant={confirming.confirm.confirmVariant ?? 'danger'}
                    onConfirm={confirming.onConfirm}
                />
            ) : null}
        </div>
    );
}
