<?php

namespace App\Enums;

/**
 * Display status of a staff account: inactive (deactivated), invited (has not chosen a password
 * yet: pending invitation or temporary password) or active.
 */
enum UserStatus: string
{
    case Active = 'active';
    case Invited = 'invited';
    case Inactive = 'inactive';

    public function label(): string
    {
        return __('enums.user_status.'.$this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $status): array => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
