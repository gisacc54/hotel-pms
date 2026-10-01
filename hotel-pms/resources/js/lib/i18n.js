import { usePage } from '@inertiajs/react';
import { Fragment, createElement, useMemo } from 'react';

// Translation keys are the PHP __() keys, e.g. t('ui.table.search') reads lang/en/ui.php['table']['search'].
// HandleInertiaRequests shares the FRONTEND_GROUPS ('ui', 'enums') once as the `translations` prop.

const lookup = (tree, key) =>
    key.split('.').reduce((node, part) => (node !== null && typeof node === 'object' ? node[part] : undefined), tree);

const ucfirst = (value) => value.charAt(0).toUpperCase() + value.slice(1);

// Laravel-style placeholders in a single pass (like PHP's strtr): :name, :Name and :NAME.
// A function replacer keeps "$&"-style sequences in user text literal and never re-substitutes a value.
export function replacePlaceholders(line, values = {}) {
    return line.replace(/:([A-Za-z_][A-Za-z0-9_]*)/g, (match, name) => {
        for (const [key, raw] of Object.entries(values)) {
            const value = String(raw ?? '');

            if (name === key) {
                return value;
            }

            if (name === ucfirst(key)) {
                return ucfirst(value);
            }

            if (name === key.toUpperCase()) {
                return value.toUpperCase();
            }
        }

        return match;
    });
}

// The subset of trans_choice() the UI uses: "{0} none|{1} one|[2,*] many" or "one|many".
function choose(line, count, locale) {
    const segments = line.split('|');
    const condition = /^\s*[{[]([^\]{}[]*)[\]}]\s*/;

    for (const segment of segments) {
        const match = condition.exec(segment);

        if (!match) {
            continue;
        }

        const range = match[1];
        const text = segment.slice(match[0].length);

        if (range.includes(',')) {
            const [from, to] = range.split(',').map((part) => part.trim());

            if ((from === '*' || count >= Number(from)) && (to === '*' || count <= Number(to))) {
                return text;
            }
        } else if (Number(range) === count) {
            return text;
        }
    }

    const plain = segments.map((segment) => segment.replace(condition, ''));

    if (plain.length === 1) {
        return plain[0];
    }

    return plain[new Intl.PluralRules(locale).select(count) === 'one' ? 0 : 1];
}

// Like replacePlaceholders, but values may be React nodes (e.g. <b>{count}</b>).
function rich(line, values) {
    return line
        .split(/(:[A-Za-z_][A-Za-z0-9_]*)/)
        .map((part, index) =>
            part.startsWith(':') && Object.prototype.hasOwnProperty.call(values, part.slice(1))
                ? createElement(Fragment, { key: index }, values[part.slice(1)])
                : part,
        );
}

export function makeTranslator(tree = {}, locale = 'en') {
    const get = (key) => {
        const value = lookup(tree, key);

        return typeof value === 'string' ? value : null;
    };

    // A missing key shows the English fallback when one is given (error pages rendered before the
    // translations prop exists), otherwise the key itself, so gaps are visible instead of silent.
    const t = (key, values = {}, fallback = null) => {
        const line = get(key) ?? fallback;

        return line === null ? key : replacePlaceholders(line, values);
    };

    t.has = (key) => get(key) !== null;
    t.choice = (key, count, values = {}) => {
        const line = get(key);

        return line === null ? key : replacePlaceholders(choose(line, count, locale), { count, ...values });
    };
    // With a count, the plural form is picked first, so "<b>3</b> guests" can bold a plural count.
    t.rich = (key, values = {}, count = null) => {
        const line = get(key);

        if (line === null) {
            return key;
        }

        return rich(count === null ? line : choose(line, count, locale), values);
    };

    return t;
}

export function useT() {
    const { translations, locale } = usePage().props;

    return useMemo(() => makeTranslator(translations ?? {}, locale || 'en'), [translations, locale]);
}
