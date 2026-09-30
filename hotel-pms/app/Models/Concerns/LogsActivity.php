<?php

namespace App\Models\Concerns;

use App\Support\Activity\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes created / updated / deleted entries to the activity log (FR-1.7), inside the same
 * transaction as the change. Models may override activityExcluded() and activityLabel().
 * Bulk query-builder writes bypass model events: log those with ActivityLogger::log().
 *
 * @mixin Model
 */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(fn (Model $model) => app(ActivityLogger::class)->modelEvent('created', $model));
        static::updated(fn (Model $model) => app(ActivityLogger::class)->modelEvent('updated', $model));
        static::deleted(fn (Model $model) => app(ActivityLogger::class)->modelEvent('deleted', $model));
    }
}
