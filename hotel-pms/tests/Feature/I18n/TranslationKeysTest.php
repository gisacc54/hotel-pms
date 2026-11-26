<?php

namespace Tests\Feature\I18n;

use App\Enums\AdjustmentType;
use App\Enums\BulkOperation;
use App\Enums\CancellationFeeType;
use App\Enums\ExtraPricingMode;
use App\Enums\FolioLineType;
use App\Enums\InvoiceType;
use App\Enums\MealPlan;
use App\Enums\OtaPayoutKind;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethodType;
use App\Enums\Permission;
use App\Enums\PricingMode;
use App\Enums\RateField;
use App\Enums\Role;
use App\Enums\TaxBasis;
use App\Enums\TaxCalculation;
use App\Enums\UserStatus;
use App\Models\Concerns\LogsActivity;
use App\Services\StaffUserService;
use App\Support\Translations;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * All user-facing text comes from lang/en (CLAUDE.md). Every key the code uses must exist, so no
 * screen ever shows a raw key such as "ui.users.title".
 */
class TranslationKeysTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function frontend(): array
    {
        return Translations::forFrontend('en');
    }

    private function frontendHas(string $key): bool
    {
        return in_array(Str::before($key, '.'), Translations::FRONTEND_GROUPS, true)
            && is_string(Arr::get($this->frontend(), $key));
    }

    /**
     * @return array<string, string> relative path => contents of the React sources
     */
    private function reactSources(): array
    {
        $sources = [];

        foreach (File::allFiles(resource_path('js')) as $file) {
            if (in_array($file->getExtension(), ['js', 'jsx'], true) && ! str_ends_with($file->getFilename(), '.test.js')) {
                $sources[$file->getRelativePathname()] = $file->getContents();
            }
        }

        return $sources;
    }

    /**
     * @return list<string> the `key: '…'` values of a constant array such as NAV_ITEMS
     */
    private function itemKeys(string $relativePath, string $constant): array
    {
        $source = $this->reactSources()[$relativePath];
        $this->assertSame(1, preg_match('/const '.$constant.' = \[(.*?)\n\];/s', $source, $block), "{$constant} not found in {$relativePath}");
        preg_match_all("/\\{\\s*key:\\s*'([a-z_]+)'/", $block[1], $matches);
        $this->assertNotEmpty($matches[1]);

        return $matches[1];
    }

    public function test_every_literal_key_used_in_react_exists(): void
    {
        $missing = [];
        $count = 0;

        foreach ($this->reactSources() as $path => $source) {
            preg_match_all('/\bt(?:\.choice|\.rich|\.has)?\(\s*([\'"])([^\'"]+)\1/', $source, $matches);

            foreach ($matches[2] as $key) {
                $count++;

                if (! $this->frontendHas($key)) {
                    $missing[] = "{$path}: {$key}";
                }
            }
        }

        $this->assertGreaterThan(100, $count, 'The scan found the t() calls.');
        $this->assertSame([], $missing);
    }

    public function test_every_key_built_at_runtime_in_react_exists(): void
    {
        $keys = [];

        foreach ([403, 404, 500, 503] as $status) {
            $keys[] = "ui.errors.{$status}.title";
            $keys[] = "ui.errors.{$status}.message";
        }

        foreach ($this->itemKeys('Layouts/AdminLayout.jsx', 'NAV_ITEMS') as $item) {
            $keys[] = "ui.nav.{$item}";
        }

        foreach (['create', 'edit', 'details', 'check_in', 'bill'] as $crumb) {
            $keys[] = "ui.crumbs.{$crumb}";
        }

        foreach ($this->itemKeys('Pages/Dashboard.jsx', 'SETUP_ITEMS') as $item) {
            $keys[] = "ui.dashboard.setup.{$item}.title";
            $keys[] = "ui.dashboard.setup.{$item}.text";
        }

        foreach ([StaffUserService::ONBOARD_INVITATION, StaffUserService::ONBOARD_TEMPORARY_PASSWORD] as $option) {
            $keys[] = "ui.users.onboarding.{$option}.title";
            $keys[] = "ui.users.onboarding.{$option}.text";
        }

        foreach (range(1, 7) as $day) {
            $keys[] = "ui.weekdays.{$day}";
        }

        foreach (PricingMode::values() as $mode) {
            $keys[] = "ui.rate_plans.pricing_mode.{$mode}";
        }

        foreach ($this->statusMaps() as $map => $values) {
            foreach ($values as $value) {
                $keys[] = "enums.{$map}.{$value}";
            }
        }

        $this->assertSame([], array_values(array_filter($keys, fn (string $key): bool => ! $this->frontendHas($key))));
    }

    /**
     * @return array<string, list<string>> StatusBadge STATUS_MAPS: map => values
     */
    private function statusMaps(): array
    {
        $source = $this->reactSources()['Components/StatusBadge.jsx'];
        $this->assertSame(1, preg_match('/export const STATUS_MAPS = \{(.*?)\n\};/s', $source, $block));
        preg_match_all('/^    ([a-z_]+): \{(.*?)^    \},/sm', $block[1], $maps, PREG_SET_ORDER);

        $result = [];

        foreach ($maps as [, $map, $body]) {
            preg_match_all('/^        ([a-z_]+):/m', $body, $values);
            $result[$map] = $values[1];
        }

        $this->assertNotEmpty($result);

        return $result;
    }

    public function test_status_badges_use_the_backend_enum_values(): void
    {
        $maps = $this->statusMaps();

        $this->assertEqualsCanonicalizing(array_column(Role::cases(), 'value'), $maps['role']);
        $this->assertEqualsCanonicalizing(array_column(UserStatus::cases(), 'value'), $maps['user_status']);
        $this->assertEqualsCanonicalizing(['true', 'false'], $maps['active']);
    }

    public function test_every_literal_key_used_in_php_exists(): void
    {
        $missing = [];
        $count = 0;
        $pattern = '/(?:\b__|\btrans|\btrans_choice|Lang::has|Lang::get|@lang)\(\s*([\'"])([a-z0-9_.\-]+)\1\s*[,)]/i';

        foreach (['app', 'bootstrap', 'config', 'database', 'resources/views', 'routes'] as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                preg_match_all($pattern, $file->getContents(), $matches);

                foreach ($matches[2] as $key) {
                    $count++;

                    if (! Lang::has($key, 'en', false)) {
                        $missing[] = "{$directory}/{$file->getRelativePathname()}: {$key}";
                    }
                }
            }
        }

        $this->assertGreaterThan(50, $count, 'The scan found the __() calls.');
        $this->assertSame([], $missing);
    }

    public function test_every_activity_event_has_a_label(): void
    {
        $events = [];

        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all("/->log\\(\\s*'([a-z_]+\\.[a-z_]+)'/", $file->getContents(), $matches);
            array_push($events, ...$matches[1]);
        }

        $this->assertContains('auth.login', $events, 'The scan found the ActivityLogger calls.');

        foreach (File::allFiles(app_path('Models')) as $file) {
            $class = 'App\\Models\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

            if (class_exists($class) && in_array(LogsActivity::class, class_uses_recursive($class), true)) {
                $alias = (new $class)->getMorphClass();

                foreach (['created', 'updated', 'deleted'] as $verb) {
                    $events[] = "{$alias}.{$verb}";
                }

                $this->assertTrue(Lang::has("activity.subjects.{$alias}", 'en', false), "No subject label for {$alias}");
            }
        }

        $missing = array_values(array_filter(array_unique($events), fn (string $event): bool => ! is_string(Lang::get("activity.events.{$event}"))));

        $this->assertSame([], $missing);
    }

    public function test_every_enum_case_has_a_label(): void
    {
        $enums = [
            ...Role::cases(), ...Permission::cases(), ...UserStatus::cases(), ...MealPlan::cases(), ...PricingMode::cases(),
            ...AdjustmentType::cases(), ...CancellationFeeType::cases(), ...TaxCalculation::cases(), ...TaxBasis::cases(),
            ...ExtraPricingMode::cases(), ...PaymentMethodType::cases(), ...RateField::cases(), ...BulkOperation::cases(),
            ...PaymentKind::cases(), ...FolioLineType::cases(), ...InvoiceType::cases(), ...OtaPayoutKind::cases(),
        ];

        foreach ($enums as $case) {
            $this->assertStringNotContainsString('enums.', $case->label(), $case::class.'::'.$case->name);
        }
    }
}
