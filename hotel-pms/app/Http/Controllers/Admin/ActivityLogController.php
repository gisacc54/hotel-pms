<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Hotel\HotelClock;
use App\Support\PerPage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The activity log (FR-1.7): who changed what and when. Admin, Manager and Accountant
 * (activity_log.view). Read-only; entries can never be edited or deleted.
 */
class ActivityLogController extends Controller
{
    /**
     * @var list<string>
     */
    private const SUBJECT_TYPES = [
        'hotel', 'user', 'room_type', 'room', 'room_block', 'rate_plan', 'rate_season', 'cancellation_policy', 'tax', 'extra', 'payment_method',
        'guest', 'booking',
    ];

    public function index(Request $request, HotelClock $clock): Response
    {
        $filters = $request->only(['user_id', 'event', 'subject_type', 'from', 'to', 'search', PerPage::KEY]);
        $perPage = PerPage::control($request, 25);

        $today = $clock->today();
        $from = $this->date($filters['from'] ?? null) ?? $today->subDays(29)->toDateString();
        $to = $this->date($filters['to'] ?? null) ?? $today->toDateString();

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        [$start, $end] = $clock->utcRange($from, $to);
        $events = $this->eventLabels();

        $entries = ActivityLog::query()
            ->with('user:id,name')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->when(ctype_digit((string) ($filters['user_id'] ?? '')), fn (Builder $query) => $query->where('user_id', (int) $filters['user_id']))
            ->when(isset($events[$filters['event'] ?? '']), fn (Builder $query) => $query->where('event', $filters['event']))
            ->when(in_array($filters['subject_type'] ?? null, self::SUBJECT_TYPES, true), fn (Builder $query) => $query->where('subject_type', $filters['subject_type']))
            ->when(is_string($filters['search'] ?? null) ? trim($filters['search']) : '', function (Builder $query, string $search): void {
                $query->whereLike('subject_label', '%'.addcslashes($search, '%_\\').'%');
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage['size'])
            ->withQueryString()
            ->through(fn (ActivityLog $entry): array => [
                'id' => $entry->id,
                'created_at' => $entry->created_at?->toIso8601String(),
                'user' => $entry->user ? ['id' => $entry->user->id, 'name' => $entry->user->name] : null,
                'causer_type' => $entry->causer_type,
                'event' => $entry->event,
                'event_label' => $events[$entry->event] ?? $entry->event,
                'subject_type' => $entry->subject_type,
                'subject_type_label' => $entry->subject_type ? __('activity.subjects.'.$entry->subject_type) : null,
                'subject_label' => $entry->subject_label,
                'changes' => $this->changes($entry),
                'properties' => $entry->properties,
                'ip_address' => $entry->ip_address,
            ]);

        return Inertia::render('ActivityLog/Index', [
            'entries' => $entries,
            'filters' => (object) [...$filters, 'from' => $from, 'to' => $to],
            'perPage' => $perPage,
            'userOptions' => User::query()->inCurrentHotel()->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user): array => ['value' => (string) $user->id, 'label' => $user->name])->all(),
            'eventOptions' => collect($events)->map(fn (string $label, string $event): array => ['value' => $event, 'label' => $label])->values()->all(),
            'subjectTypeOptions' => array_map(fn (string $type): array => ['value' => $type, 'label' => __('activity.subjects.'.$type)], self::SUBJECT_TYPES),
        ]);
    }

    /**
     * @return list<array{field: string, label: string, old: mixed, new: mixed}>
     */
    private function changes(ActivityLog $entry): array
    {
        $old = $entry->old_values ?? [];
        $new = $entry->new_values ?? [];

        return collect(array_unique([...array_keys($old), ...array_keys($new)]))
            ->map(fn (string $field): array => [
                'field' => $field,
                'label' => $this->fieldLabel($field),
                'old' => $old[$field] ?? null,
                'new' => $new[$field] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * "max_adults" → "maximum adults"; calendar values "2026-12-04.price" → "2026-12-04 · price".
     */
    private function fieldLabel(string $field): string
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})\.([a-z_]+)$/', $field, $matches) === 1) {
            return $matches[1].' · '.(Lang::has('enums.rate_field.'.$matches[2]) ? __('enums.rate_field.'.$matches[2]) : Str::headline($matches[2]));
        }

        return Lang::has('validation.attributes.'.$field) ? __('validation.attributes.'.$field) : Str::headline($field);
    }

    /**
     * Event key => label, from lang/en/activity.php (e.g. "room_type.updated" => "Room type updated").
     *
     * @return array<string, string>
     */
    private function eventLabels(): array
    {
        $labels = Arr::dot((array) __('activity.events'));
        asort($labels, SORT_NATURAL | SORT_FLAG_CASE);

        return $labels;
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }
}
