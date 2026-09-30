<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Meals included in a rate plan (FR-2.4); mapped to Channex meal types in M5.
 */
enum MealPlan: string
{
    use HasLabels;

    private const LABELS = 'meal_plan';

    case RoomOnly = 'room_only';
    case Breakfast = 'breakfast';
    case HalfBoard = 'half_board';
    case FullBoard = 'full_board';
    case AllInclusive = 'all_inclusive';
}
