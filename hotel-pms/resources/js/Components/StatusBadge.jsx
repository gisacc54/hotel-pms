import { useT } from '../lib/i18n';

/**
 * Status value → tag colour, per map. Keys must equal the backend values (App\Enums\*);
 * labels come from lang/en/enums.php as `enums.<map>.<value>`. `active` takes booleans
 * (String(true) === 'true').
 */
export const STATUS_MAPS = {
    booking_status: {
        confirmed: 'tag-blue',
        checked_in: 'tag-green',
        checked_out: 'tag-mute',
        cancelled: 'tag-danger',
        no_show: 'tag-warn',
    },
    booking_source: {
        walk_in: 'tag-mute',
        phone: 'tag-mute',
        email: 'tag-mute',
        whatsapp: 'tag-mute',
        ota: 'tag-purple',
    },
    payment_status: {
        unpaid: 'tag-danger',
        deposit_paid: 'tag-amber',
        partly_paid: 'tag-amber',
        paid: 'tag-green',
        prepaid_via_ota: 'tag-blue',
        refunded: 'tag-purple',
    },
    room_status: {
        clean: 'tag-green',
        dirty: 'tag-amber',
        inspected: 'tag-blue',
        out_of_order: 'tag-danger',
    },
    sync_status: {
        pending: 'tag-amber',
        sent: 'tag-green',
        failed: 'tag-danger',
    },
    active: {
        true: 'tag-green',
        false: 'tag-mute',
    },
    user_status: {
        active: 'tag-green',
        invited: 'tag-amber',
        inactive: 'tag-mute',
    },
    block_status: {
        active: 'tag-amber',
        released: 'tag-mute',
    },
    role: {
        admin: 'tag-perm',
        manager: 'tag-purple',
        receptionist: 'tag-green',
        housekeeping: 'tag-amber',
        accountant: 'tag-mute',
    },
};

const humanize = (value) => `${value}`.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

/** The translated label of a status value (for filters and selects as well as badges). */
export function statusLabel(t, map, value) {
    const key = typeof map === 'string' ? `enums.${map}.${value}` : null;

    return key && t.has(key) ? t(key) : humanize(value);
}

/** [{value, label}] options for a map, e.g. for a FilterPopover field. */
export function statusOptions(t, map) {
    return Object.keys(STATUS_MAPS[map] ?? {}).map((value) => ({ value, label: statusLabel(t, map, value) }));
}

export default function StatusBadge({ value, map, label }) {
    const t = useT();

    if (value === null || value === undefined || value === '') {
        return null;
    }

    const variants = typeof map === 'string' ? STATUS_MAPS[map] : map;
    const key = String(value);

    return <span className={`cell-tag ${variants?.[key] ?? 'tag-mute'}`}>{label ?? statusLabel(t, map, key)}</span>;
}
