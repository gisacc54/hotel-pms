import { useEffect, useLayoutEffect, useRef, useState } from 'react';

/** Popover open-state with outside-click + Escape handling. */
export function usePopover() {
    const [open, setOpen] = useState(false);
    const ref = useRef(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onDoc = (e) => {
            if (ref.current && !ref.current.contains(e.target)) {
                setOpen(false);
            }
        };

        const onKey = (e) => e.key === 'Escape' && setOpen(false);

        document.addEventListener('mousedown', onDoc);
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('mousedown', onDoc);
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    return { open, setOpen, ref };
}

/**
 * Popover whose panel is positioned with `position: fixed` (anchored to the
 * trigger) so it escapes any ancestor `overflow: hidden` (e.g. the table card).
 * Returns `panelStyle` to spread onto the panel. `align` pins the panel's
 * right or left edge to the trigger.
 */
export function useAnchoredPopover(align = 'right') {
    const { open, setOpen, ref } = usePopover();
    const triggerRef = useRef(null);
    const panelRef = useRef(null);
    const [coords, setCoords] = useState(null);

    useLayoutEffect(() => {
        if (!open || !triggerRef.current) {
            return;
        }

        const place = () => {
            const r = triggerRef.current.getBoundingClientRect();
            // Clamp so the panel never leaves the viewport on narrow screens:
            // the panel renders (hidden) before this runs, so it is measurable.
            const panelW = panelRef.current?.offsetWidth ?? 0;

            if (align === 'left') {
                setCoords({ top: r.bottom + 6, left: Math.max(8, Math.min(r.left, window.innerWidth - panelW - 8)) });
            } else {
                setCoords({
                    top: r.bottom + 6,
                    right: Math.min(Math.max(8, window.innerWidth - r.right), Math.max(8, window.innerWidth - panelW - 8)),
                });
            }
        };

        place();
        window.addEventListener('resize', place);
        window.addEventListener('scroll', place, true);

        return () => {
            window.removeEventListener('resize', place);
            window.removeEventListener('scroll', place, true);
        };
    }, [open, align]);

    const panelStyle = coords ? { position: 'fixed', left: 'auto', ...coords } : { position: 'fixed', visibility: 'hidden' };

    return { open, setOpen, ref, triggerRef, panelRef, panelStyle };
}

/** Build a URL with a query object, dropping empty values. */
export function buildUrl(baseUrl, query) {
    const params = new URLSearchParams();

    Object.entries(query).forEach(([key, value]) => {
        if (value !== undefined && value !== null && value !== '') {
            params.set(key, value);
        }
    });

    const qs = params.toString();

    return qs ? `${baseUrl}?${qs}` : baseUrl;
}

// The page-size query key (App\Support\PerPage::KEY). Filters rebuild the URL from their own
// values, so they carry the current page size forward explicitly or it would reset to the default.
export const PAGE_SIZE_KEY = 'per_page';

export function currentPageSize(url, key = PAGE_SIZE_KEY) {
    const query = url.includes('?') ? url.slice(url.indexOf('?') + 1).split('#')[0] : '';

    return new URLSearchParams(query).get(key) ?? undefined;
}
