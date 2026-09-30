<?php

namespace Tests\Unit;

use App\Support\PerPage;
use Illuminate\Http\Request;
use Tests\TestCase;

class PerPageTest extends TestCase
{
    /**
     * The property that matters most: a value nobody offered must fall back to
     * the table's own default. If this ever loosened, a hand-typed or stale
     * ?per_page could set an arbitrary page size on every table in the app.
     */
    public function test_an_unrecognised_value_falls_back_to_the_table_default(): void
    {
        $junk = ['abc', '', ' ', '0', '-5', '999', '25x', '1e3', null, false, ['1'], 12.5];

        foreach ($junk as $raw) {
            $this->assertSame(
                '15',
                PerPage::value($raw, 15),
                'unexpected pass-through for: '.var_export($raw, true),
            );
        }
    }

    public function test_each_offered_size_resolves_to_itself(): void
    {
        foreach ([10, 15, 25, 50] as $size) {
            $this->assertSame((string) $size, PerPage::value((string) $size, 15));
            $this->assertSame($size, PerPage::size((string) $size, 15));
        }
    }

    public function test_all_resolves_to_the_cap_but_keeps_its_own_value(): void
    {
        // The two differ on purpose: the footer binds to the value, because a
        // paginator reporting 500 cannot say whether that was "All" or 500.
        $this->assertSame(PerPage::ALL, PerPage::value('all', 15));
        $this->assertSame(PerPage::CAP, PerPage::size(PerPage::ALL, 15));
    }

    /** A bulk POST sends one field per row, and PHP drops everything past 1000. */
    public function test_the_cap_stays_under_the_php_input_variable_ceiling(): void
    {
        $this->assertLessThan(1000, PerPage::CAP);
    }

    public function test_a_table_default_off_the_standard_ladder_is_offered(): void
    {
        $values = array_column(PerPage::options(20), 'value');

        $this->assertSame(['10', '15', '20', '25', '50', 'all'], $values);
    }

    public function test_a_table_default_already_on_the_ladder_is_not_duplicated(): void
    {
        $values = array_column(PerPage::options(15), 'value');

        $this->assertSame(['10', '15', '25', '50', 'all'], $values);
        $this->assertSame(1, count(array_keys($values, '15', true)));
    }

    /** A table can keep an extra size it already offered; nothing anyone relies on should vanish. */
    public function test_a_table_can_keep_an_extra_size_it_already_offered(): void
    {
        $values = array_column(PerPage::options(25, [100]), 'value');

        $this->assertSame(['10', '15', '25', '50', '100', 'all'], $values);

        // A size the footer offers must also be accepted when it is chosen.
        $this->assertSame('100', PerPage::value('100', 25, [100]));
        $this->assertSame(100, PerPage::control(Request::create('/x?per_page=100'), 25, extra: [100])['size']);

        // ...and still rejected on a table that does not offer it.
        $this->assertSame('25', PerPage::value('100', 25));
    }

    /** paginate(0) builds a paginator whose lastPage() divides by the page size. */
    public function test_size_is_never_less_than_one(): void
    {
        $this->assertSame(1, PerPage::size(PerPage::ALL, 15, 0));
        $this->assertSame(1, PerPage::size(PerPage::ALL, 15, -10));
        $this->assertSame(15, PerPage::size('abc', 15));
    }

    public function test_control_reports_the_choice_and_its_consequence(): void
    {
        $control = PerPage::control(Request::create('/x?per_page=all'), 25);

        $this->assertSame('per_page', $control['key']);
        $this->assertSame('all', $control['value']);
        $this->assertSame(PerPage::CAP, $control['size']);
        $this->assertSame(25, $control['default']);
    }

    /** Pages that stack several tables give each its own key so they resize apart. */
    public function test_control_reads_a_custom_parameter(): void
    {
        $request = Request::create('/x?msize=10&asize=50');

        $this->assertSame(10, PerPage::control($request, 15, 'msize')['size']);
        $this->assertSame(50, PerPage::control($request, 15, 'asize')['size']);
        // A table whose key is absent stays at its own default.
        $this->assertSame(15, PerPage::control($request, 15, 'rsize')['size']);
    }

    public function test_the_all_option_label_is_translated(): void
    {
        $all = collect(PerPage::options(15))->firstWhere('value', PerPage::ALL);

        $this->assertSame(__('ui.pager.all'), $all['label']);
        $this->assertSame('All', $all['label']);
    }
}
