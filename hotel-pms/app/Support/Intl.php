<?php

namespace App\Support;

use DateTimeZone;
use ResourceBundle;

/**
 * Country, currency and time zone lists from ICU (PHP intl), for hotel settings (FR-2.1).
 */
final class Intl
{
    /**
     * ICU region codes that are not countries.
     *
     * @var list<string>
     */
    private const NOT_COUNTRIES = ['EU', 'EZ', 'UN', 'QO', 'ZZ', 'XA', 'XB'];

    /**
     * ISO 3166-1 alpha-2 code => English name, sorted by name.
     *
     * @return array<string, string>
     */
    public static function countries(string $locale = 'en'): array
    {
        $countries = [];
        $bundle = ResourceBundle::create($locale, 'ICUDATA-region')?->get('Countries');

        foreach ($bundle ?? [] as $code => $name) {
            if (preg_match('/^[A-Z]{2}$/', (string) $code) === 1 && ! in_array($code, self::NOT_COUNTRIES, true)) {
                $countries[(string) $code] = (string) $name;
            }
        }

        asort($countries, SORT_NATURAL | SORT_FLAG_CASE);

        return $countries;
    }

    public static function currencyName(string $code, string $locale = 'en'): string
    {
        $entry = ResourceBundle::create($locale, 'ICUDATA-curr')?->get('Currencies')?->get($code);

        return $entry !== null ? (string) $entry->get(1) : $code;
    }

    /**
     * Canonical IANA time zone identifiers.
     *
     * @return list<string>
     */
    public static function timezones(): array
    {
        return DateTimeZone::listIdentifiers();
    }
}
