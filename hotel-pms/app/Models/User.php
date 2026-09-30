<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Concerns\LogsActivity;
use App\Support\Hotel\CurrentHotel;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

/**
 * A staff account (FR-1.1 … FR-1.4). Users belong to one hotel but are NOT globally scoped:
 * authentication finds them by their globally unique email before any hotel is known. Queries
 * for staff lists use inCurrentHotel(); route binding is limited to the current hotel.
 *
 * @property Collection<int, Role> $roles
 */
#[Fillable(['name', 'email', 'roles', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
#[DateFormat('Y-m-d H:i:sP')]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, LogsActivity, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'roles' => AsEnumCollection::of(Role::class),
        ];
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    /**
     * Staff of the current hotel.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function inCurrentHotel(Builder $query): void
    {
        $query->where($query->qualifyColumn('hotel_id'), app(CurrentHotel::class)->id());
    }

    /**
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function withRole(Builder $query, Role $role): void
    {
        $query->whereJsonContains($query->qualifyColumn('roles'), $role->value);
    }

    /**
     * Another hotel's user id in a URL is a 404, like every other hotel-owned record.
     */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)
            ->where($this->qualifyColumn('hotel_id'), app(CurrentHotel::class)->id());
    }

    public function hasRole(Role $role): bool
    {
        return $this->roles->contains($role);
    }

    /**
     * Union of the permissions of the user's roles; none at all for a deactivated account.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        if (! $this->is_active) {
            return [];
        }

        return $this->roles
            ->flatMap(fn (Role $role): array => $role->permissions())
            ->unique(fn (Permission $permission): string => $permission->value)
            ->values()
            ->all();
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * @return list<string>
     */
    public function permissionValues(): array
    {
        return array_map(fn (Permission $permission): string => $permission->value, $this->permissions());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function roleOptions(): array
    {
        return $this->roles->map(fn (Role $role): array => ['value' => $role->value, 'label' => $role->label()])->values()->all();
    }

    public function status(): UserStatus
    {
        return match (true) {
            ! $this->is_active => UserStatus::Inactive,
            $this->password_changed_at === null => UserStatus::Invited,
            default => UserStatus::Active,
        };
    }

    /**
     * Login and password bookkeeping is recorded as its own auth.* events, not as field changes.
     *
     * @return list<string>
     */
    public function activityExcluded(): array
    {
        return ['last_login_at', 'password_changed_at', 'email_verified_at'];
    }

    public function activityLabel(): string
    {
        return $this->name;
    }
}
