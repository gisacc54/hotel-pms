<?php

namespace App\Support\Activity;

use App\Models\ActivityLog;
use App\Models\Hotel;
use App\Models\User;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Writes the activity log (FR-1.7): model changes (through the LogsActivity trait) and custom
 * events such as logins or deactivations. Entries are written inside the caller's transaction, so
 * a rolled-back change leaves no log row. Resolve it from the container per use (never a singleton:
 * it depends on the scoped CurrentHotel).
 */
final class ActivityLogger
{
    /**
     * Attributes that never go into the log.
     *
     * @var list<string>
     */
    private const ALWAYS_EXCLUDED = ['id', 'hotel_id', 'password', 'remember_token', 'created_at', 'updated_at'];

    public function __construct(private readonly CurrentHotel $currentHotel) {}

    /**
     * @param  string  $event  translation key under lang/en/activity.php "events", e.g. "auth.login"
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     * @param  array<string, mixed>  $properties
     * @param  'user'|'system'|'channex'|null  $causerType
     */
    public function log(
        string $event,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        array $properties = [],
        ?User $actor = null,
        ?int $hotelId = null,
        ?string $batchId = null,
        ?string $causerType = null,
    ): ActivityLog {
        $hotelId ??= $this->hotelIdFor($subject);
        $actor ??= Auth::guard('web')->user();
        $request = $this->currentRequest();

        // Inside the entry's hotel, so a label may use the subject's hotel-scoped relations.
        return $this->currentHotel->run($hotelId, function () use ($event, $subject, $old, $new, $properties, $actor, $hotelId, $batchId, $causerType, $request): ActivityLog {
            $entry = new ActivityLog;
            $entry->forceFill([
                'hotel_id' => $hotelId,
                'user_id' => $actor?->getKey(),
                'causer_type' => $causerType ?? ($actor !== null ? 'user' : 'system'),
                'event' => $event,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'subject_label' => $subject !== null ? Str::limit($this->labelFor($subject), 250) : null,
                'old_values' => $old,
                'new_values' => $new,
                'properties' => $properties === [] ? null : $properties,
                'ip_address' => $request?->ip(),
                'user_agent' => $request !== null ? Str::limit((string) $request->userAgent(), 500, '') ?: null : null,
                'request_id' => Context::get('request_id'),
                'batch_id' => $batchId,
            ])->save();

            return $entry;
        });
    }

    /**
     * Log a model event with the changed values, formatted through the model's casts.
     * Updates that only touch excluded attributes log nothing.
     *
     * @param  'created'|'updated'|'deleted'  $verb
     */
    public function modelEvent(string $verb, Model $model): ?ActivityLog
    {
        $excluded = array_merge(self::ALWAYS_EXCLUDED, method_exists($model, 'activityExcluded') ? $model->activityExcluded() : []);

        if ($verb === 'updated') {
            $keys = array_values(array_diff(array_keys($model->getChanges()), $excluded));

            if ($keys === []) {
                return null;
            }

            $before = $model->newInstance([], true)->setRawAttributes(array_merge($model->getAttributes(), $model->getPrevious()), true);

            return $this->log(
                $model->getMorphClass().'.updated',
                $model,
                Arr::only($before->attributesToArray(), $keys),
                Arr::only($model->attributesToArray(), $keys),
            );
        }

        $values = Arr::except($model->attributesToArray(), $excluded);

        return $this->log(
            $model->getMorphClass().'.'.$verb,
            $model,
            $verb === 'deleted' ? $values : null,
            $verb === 'created' ? $values : null,
        );
    }

    private function hotelIdFor(?Model $subject): int
    {
        if ($subject instanceof Hotel) {
            return (int) $subject->getKey();
        }

        $hotelId = $subject?->getAttribute('hotel_id');

        return $hotelId !== null ? (int) $hotelId : $this->currentHotel->id();
    }

    private function labelFor(Model $subject): string
    {
        if (method_exists($subject, 'activityLabel')) {
            return $subject->activityLabel();
        }

        return (string) $subject->getKey();
    }

    /**
     * The HTTP request, if we are inside one (IP and user agent are only logged for staff actions
     * made in the browser, never for console or queue work).
     */
    private function currentRequest(): ?Request
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }

        $request = request();

        return $request->route() !== null ? $request : null;
    }
}
