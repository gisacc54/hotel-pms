import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import { formatBytes, formatDateTime, formatDecimal, formatMoney, formatNumber, formatStayDate, hotelToday } from './format';

function supportedLocale(candidate) {
    try {
        return candidate && Intl.NumberFormat.supportedLocalesOf([candidate]).length > 0 ? candidate : null;
    } catch {
        return null;
    }
}

function validTimeZone(timeZone) {
    try {
        new Intl.DateTimeFormat('en', { timeZone });

        return timeZone;
    } catch {
        return 'UTC';
    }
}

// Formatting bound to the hotel's settings (shared `hotel` prop): locale, currency and time zone.
// Works before any hotel exists (guest pages, first install): falls back to <html lang> and UTC.
export function useFormat() {
    const { hotel } = usePage().props;
    const hotelLocale = hotel?.locale;
    const hotelCurrency = hotel?.currency;
    const hotelTimeZone = hotel?.timezone;

    return useMemo(() => {
        const locale = supportedLocale(hotelLocale) || supportedLocale(document.documentElement.lang) || 'en';
        const currency = hotelCurrency ?? null;
        const timeZone = hotelTimeZone ? validTimeZone(hotelTimeZone) : 'UTC';

        return {
            locale,
            currency,
            timeZone,
            money: (amount, code = currency) => formatMoney(amount, code, locale),
            decimal: (amount) => formatDecimal(amount, locale),
            number: (value) => formatNumber(value, locale),
            stayDate: (value, options) => formatStayDate(value, locale, options),
            dateTime: (value, options) => formatDateTime(value, locale, timeZone, options),
            bytes: (bytes) => formatBytes(bytes, locale),
            today: () => hotelToday(timeZone),
        };
    }, [hotelLocale, hotelCurrency, hotelTimeZone]);
}
