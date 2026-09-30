<?php

namespace App\Support;

/**
 * The translation groups the React UI reads with `t('group.key')` (resources/js/lib/i18n.js).
 * Keys are the same as PHP's __() keys; server-only groups (flash, activity, mail…) stay on the server.
 */
final class Translations
{
    /**
     * @var list<string>
     */
    public const FRONTEND_GROUPS = ['ui', 'enums'];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function forFrontend(string $locale): array
    {
        $groups = [];

        foreach (self::FRONTEND_GROUPS as $group) {
            $lines = trans($group, [], $locale);
            $groups[$group] = is_array($lines) ? $lines : [];
        }

        return $groups;
    }

    /**
     * Changes whenever a frontend translation file changes (a deploy) or the locale changes, so the
     * browser's cached copy of the once-shared `translations` prop is refreshed.
     */
    public static function version(string $locale): string
    {
        $stamps = [];

        foreach (self::FRONTEND_GROUPS as $group) {
            $path = lang_path("{$locale}/{$group}.php");
            $stamps[] = is_file($path) ? filemtime($path).':'.filesize($path) : '0';
        }

        return substr(hash('xxh128', $locale.'|'.implode('|', $stamps)), 0, 12);
    }
}
