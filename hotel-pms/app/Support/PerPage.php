<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Rows-per-page for a table footer.
 *
 * Every table keeps the size it has always used as its default; this only adds
 * the ability to change it for the current visit. The choice lives in the URL
 * and nowhere else, so a shared link carries it and a fresh visit does not.
 *
 * "All" is a capped choice, not an unlimited one — see CAP.
 */
final class PerPage
{
    /** Offered in every footer, smallest first. A table's own default is folded in by options(). */
    public const OPTIONS = [10, 15, 25, 50];

    /** The choice meaning "as many as one page can hold". */
    public const ALL = 'all';

    /**
     * What ALL resolves to, and deliberately not 1000.
     *
     * A bulk action posts one form field per selected row, and PHP's
     * max_input_vars defaults to 1000 — so a 1000-row page that the reader then
     * ticks in full would send 1001 variables, PHP would drop the overflow
     * silently, and the action would quietly act on fewer rows than were
     * selected.
     *
     * 500 clears that ceiling with room to spare.
     *
     * Nothing becomes unreachable at the cap: "All" is paginate(CAP), so the
     * pager stays live and the remaining rows are a page away.
     */
    public const CAP = 500;

    /** The default request parameter. A page with several tables passes its own. */
    public const KEY = 'per_page';

    /**
     * The canonical choice: one of OPTIONS as a string, ALL, or the table's own
     * default. Anything unrecognised becomes the default — a hand-typed or
     * stale value must never be honoured, and must never reach the view either,
     * or the footer would render a selected option that does not exist.
     *
     * Takes mixed because `?per_page[]=1` arrives as an array.
     *
     * $extra must match what options() was given, or a size the footer offers
     * would be rejected the moment it is chosen.
     *
     * @param  array<int, int>  $extra
     */
    public static function value(mixed $raw, int $default, array $extra = []): string
    {
        if (is_array($raw) || is_object($raw)) {
            return (string) $default;
        }

        $value = trim((string) $raw);

        if ($value === self::ALL) {
            return self::ALL;
        }

        return in_array($value, array_map('strval', self::choices($default, $extra)), true)
            ? $value
            : (string) $default;
    }

    /**
     * The row count a choice means. Clamped to at least 1: paginate(0) builds a
     * paginator whose lastPage() divides by the page size.
     */
    public static function size(string $value, int $default, int $cap = self::CAP): int
    {
        if ($value === self::ALL) {
            return max(1, $cap);
        }

        return max(1, ctype_digit($value) ? (int) $value : $default);
    }

    /**
     * The numeric sizes a table offers: the standard ladder plus its own
     * default, and plus anything that table already offered.
     *
     * The default has to be folded in explicitly because a paginator can only
     * report the size it is CURRENTLY using — once the reader picks 50, a list
     * derived from the paginator would lose a default of 20 for good.
     *
     * @param  array<int, int>  $extra
     * @return array<int, int>
     */
    public static function choices(int $default, array $extra = []): array
    {
        $sizes = array_unique(array_merge(self::OPTIONS, [$default], $extra));
        sort($sizes);

        return array_values(array_filter($sizes, fn (int $size): bool => $size > 0));
    }

    /**
     * The footer's option list, ALL last.
     *
     * @param  array<int, int>  $extra
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(int $default, array $extra = []): array
    {
        $options = array_map(
            fn (int $size): array => ['value' => (string) $size, 'label' => (string) $size],
            self::choices($default, $extra),
        );

        $options[] = ['value' => self::ALL, 'label' => __('ui.pager.all')];

        return $options;
    }

    /**
     * Everything one table's footer needs, in one bag.
     *
     * `value` is the reader's choice and `size` is its consequence — they differ
     * for ALL, and the selector must bind to `value`, because a paginator
     * reporting 500 cannot say whether that was "All" or a literal 500.
     *
     * @param  array<int, int>  $extra
     * @return array{key: string, value: string, size: int, default: int, cap: int,
     *               options: array<int, array{value: string, label: string}>}
     */
    public static function control(
        Request $request,
        int $default,
        string $key = self::KEY,
        int $cap = self::CAP,
        array $extra = [],
    ): array {
        $value = self::value($request->query($key), $default, $extra);

        return [
            'key' => $key,
            'value' => $value,
            'size' => self::size($value, $default, $cap),
            'default' => $default,
            'cap' => $cap,
            'options' => self::options($default, $extra),
        ];
    }
}
