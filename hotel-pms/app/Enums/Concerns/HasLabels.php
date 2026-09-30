<?php

namespace App\Enums\Concerns;

/**
 * Labels for a backed enum from lang/en/enums.php, group self::LABELS (e.g. "meal_plan"), and
 * the {value, label} options the React selects use.
 */
trait HasLabels
{
    public function label(): string
    {
        return __('enums.'.self::LABELS.'.'.$this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
