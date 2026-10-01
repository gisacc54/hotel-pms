// Pure formatting helpers (no React), so they can be unit tested with `npm run test:js`.
// Money is never turned into a float (CLAUDE.md rule 3): amounts travel as decimal strings and
// Intl formats numeric strings exactly. Stay dates are calendar dates and never shift with the
// browser's time zone; timestamps are shown in the hotel's time zone (rule 4, NFR-15/16).

export const EMPTY = '—';

const formatters = new Map();

function formatter(Ctor, locale, options = {}) {
    const key = `${Ctor.name}|${locale}|${JSON.stringify(options)}`;

    if (!formatters.has(key)) {
        formatters.set(key, new Ctor(locale, options));
    }

    return formatters.get(key);
}

const DECIMAL = /^-?\d+(\.\d+)?$/;

// Accepts decimal strings ("150000.00") and safe integers; rejects floats and anything else.
function toDecimalString(amount) {
    if (typeof amount === 'string') {
        const value = amount.trim();

        return DECIMAL.test(value) ? value : null;
    }

    if (typeof amount === 'number' && Number.isSafeInteger(amount)) {
        return String(amount);
    }

    return null;
}

// Groups digits for the locale and keeps the string's own scale ("12.5" stays "12.5").
export function formatDecimal(amount, locale = 'en') {
    const value = toDecimalString(amount);

    if (value === null) {
        return EMPTY;
    }

    const scale = Math.min(value.includes('.') ? value.split('.')[1].length : 0, 20);

    try {
        return formatter(Intl.NumberFormat, locale, {
            minimumFractionDigits: scale,
            maximumFractionDigits: scale,
        }).format(value);
    } catch {
        return value;
    }
}

export function formatMoney(amount, currency, locale = 'en') {
    const value = toDecimalString(amount);

    if (value === null) {
        return EMPTY;
    }

    if (typeof currency !== 'string' || !/^[A-Z]{3}$/.test(currency)) {
        return formatDecimal(value, locale);
    }

    try {
        return formatter(Intl.NumberFormat, locale, { style: 'currency', currency }).format(value);
    } catch {
        return `${currency} ${formatDecimal(value, locale)}`;
    }
}

// Counts (rows, nights, guests), not money.
export function formatNumber(value, locale = 'en') {
    if (typeof value !== 'number' || !Number.isFinite(value)) {
        return EMPTY;
    }

    return formatter(Intl.NumberFormat, locale).format(value);
}

const STAY_DATE = /^(\d{4})-(\d{2})-(\d{2})(?:$|T)/;

export function formatStayDate(
    value,
    locale = 'en',
    options = { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' },
) {
    const match = typeof value === 'string' ? STAY_DATE.exec(value) : null;

    if (!match) {
        return EMPTY;
    }

    const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));

    if (Number.isNaN(date.getTime())) {
        return EMPTY;
    }

    return formatter(Intl.DateTimeFormat, locale, { ...options, timeZone: 'UTC' }).format(date);
}

function isValidTimeZone(timeZone) {
    try {
        formatter(Intl.DateTimeFormat, 'en', { timeZone });

        return true;
    } catch {
        return false;
    }
}

export function formatDateTime(
    value,
    locale = 'en',
    timeZone = 'UTC',
    options = { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' },
) {
    if (!value) {
        return EMPTY;
    }

    // Laravel serialises microseconds (".123456Z"); some engines only parse milliseconds.
    const date = new Date(String(value).replace(/(\.\d{3})\d+/, '$1'));

    if (Number.isNaN(date.getTime())) {
        return EMPTY;
    }

    const zone = isValidTimeZone(timeZone) ? timeZone : 'UTC';

    return formatter(Intl.DateTimeFormat, locale, { ...options, timeZone: zone }).format(date);
}

// Today's calendar date in the hotel's time zone, as "YYYY-MM-DD" (built from parts, not a locale pattern).
export function hotelToday(timeZone = 'UTC', now = new Date()) {
    const zone = isValidTimeZone(timeZone) ? timeZone : 'UTC';
    const parts = formatter(Intl.DateTimeFormat, 'en-US', {
        timeZone: zone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(now);
    const part = (type) => parts.find((item) => item.type === type)?.value;

    return `${part('year')}-${part('month')}-${part('day')}`;
}

// The hour of the day (0–23) on the hotel's clock, e.g. to greet staff with "Good morning".
export function hotelHour(timeZone = 'UTC', now = new Date()) {
    const zone = isValidTimeZone(timeZone) ? timeZone : 'UTC';
    const hour = formatter(Intl.DateTimeFormat, 'en-US', { timeZone: zone, hour: 'numeric', hourCycle: 'h23' })
        .formatToParts(now)
        .find((item) => item.type === 'hour')?.value;

    return Number(hour) % 24;
}

// "480 KB" / "2.4 MB": binary steps, matching the server's kilobyte-based `max:` rules.
export function formatBytes(bytes, locale = 'en') {
    const size = Number(bytes);

    if (bytes === null || bytes === undefined || !Number.isFinite(size)) {
        return EMPTY;
    }

    const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte'];
    let value = size;
    let unit = 0;

    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit += 1;
    }

    return formatter(Intl.NumberFormat, locale, {
        style: 'unit',
        unit: units[unit],
        unitDisplay: 'short',
        maximumFractionDigits: unit > 0 && value < 10 ? 1 : 0,
    }).format(value);
}

export function initials(name) {
    return (
        (name || '')
            .split(' ')
            .filter(Boolean)
            .slice(0, 2)
            .map((w) => w[0].toUpperCase())
            .join('') || '··'
    );
}
