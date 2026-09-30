<?php

namespace App\Http\Controllers\Admin\Users;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Users\StoreStaffUserRequest;
use App\Http\Requests\Admin\Users\UpdateStaffUserRequest;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\StaffUserService;
use App\Support\PerPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Staff accounts (FR-1.3, FR-1.4). Admin only (users.manage, enforced on the routes and in the
 * form requests). There is no delete: accounts are deactivated.
 */
class StaffUserController extends Controller
{
    /**
     * @var list<string>
     */
    private const SORTABLE = ['name', 'email', 'last_login_at', 'created_at'];

    public function __construct(private readonly StaffUserService $staff) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'role', 'status', 'sort', 'dir', PerPage::KEY]);
        $perPage = PerPage::control($request, 15);
        $sort = in_array($filters['sort'] ?? null, self::SORTABLE, true) ? $filters['sort'] : 'name';
        $dir = ($filters['dir'] ?? null) === 'desc' ? 'desc' : 'asc';
        $actor = $request->user();
        $activeAdmins = $this->staff->activeAdminCount();

        $users = User::query()
            ->inCurrentHotel()
            ->when(is_string($filters['search'] ?? null) ? trim($filters['search']) : '', function (Builder $query, string $search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $query) => $query->whereLike('name', $like)->orWhereLike('email', $like));
            })
            ->when(Role::tryFrom((string) ($filters['role'] ?? '')), fn (Builder $query, Role $role) => $query->withRole($role))
            ->when(UserStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, UserStatus $status) => match ($status) {
                UserStatus::Inactive => $query->where('is_active', false),
                UserStatus::Invited => $query->where('is_active', true)->whereNull('password_changed_at'),
                UserStatus::Active => $query->where('is_active', true)->whereNotNull('password_changed_at'),
            })
            ->orderBy($sort, $dir)
            ->orderBy('id')
            ->paginate($perPage['size'])
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roleOptions(),
                'status' => $user->status()->value,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'is_self' => $user->is($actor),
                'can_deactivate' => $this->staff->canDeactivate($user, $actor, $activeAdmins),
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => (object) $filters,
            'perPage' => $perPage,
            'roleOptions' => Role::options(),
            'statusOptions' => UserStatus::options(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Users/Create', [
            'roleOptions' => Role::options(),
            'passwordMin' => AppServiceProvider::PASSWORD_MIN,
        ]);
    }

    public function store(StoreStaffUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $this->staff->create($validated, $validated['onboarding'], $validated['temporary_password'] ?? null);

        if ($validated['onboarding'] === StaffUserService::ONBOARD_INVITATION) {
            try {
                $this->staff->sendInvitation($user);
            } catch (Throwable $e) {
                report($e);
                Log::warning('Staff invitation email could not be sent.', ['user_id' => $user->id]);

                return redirect()->route('admin.users.index')
                    ->with('error', __('flash.invitation_failed', ['name' => $user->name]));
            }

            return redirect()->route('admin.users.index')->with('success', __('flash.user_invited', ['name' => $user->name]));
        }

        return redirect()->route('admin.users.index')->with('success', __('flash.user_created', ['name' => $user->name]));
    }

    public function edit(Request $request, User $user): Response
    {
        return Inertia::render('Users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roles->map(fn (Role $role): string => $role->value)->values()->all(),
                'status' => $user->status()->value,
                'is_active' => $user->is_active,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ],
            'roleOptions' => Role::options(),
            'isSelf' => $user->is($request->user()),
            'canDeactivate' => $this->staff->canDeactivate($user, $request->user()),
        ]);
    }

    public function update(UpdateStaffUserRequest $request, User $user): RedirectResponse
    {
        $this->staff->update($user, $request->validated(), $request->user());

        return redirect()->route('admin.users.index')->with('success', __('flash.user_updated', ['name' => $user->name]));
    }
}
