<?php

namespace App\Modules\Access\Http\Controllers;

use App\Modules\Access\Actions\DeleteAccount;
use App\Modules\Access\Http\Resources\ManagedUserResource;
use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\AccessControl;
use App\Modules\Access\Services\TemporaryPassword;
use App\Modules\Access\Support\Device;
use App\Modules\Users\Enums\AccountStatus;
use App\Modules\Users\Models\User;
use App\Modules\Users\Services\SessionControl;
use App\Shared\Http\Controllers\Controller;
use App\Shared\Support\Like;
use App\Support\Contract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function __construct(private readonly AccessControl $access) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:'.Contract::SEARCH_MAX],
            'status' => ['nullable', Rule::enum(AccountStatus::class)],
            'role' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Contract::PER_PAGE_MAX],
        ]);
        $counts = User::query()->toBase()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        $users = User::query()->with('role')
            ->when($input['search'] ?? null, fn ($query, string $search) => $query->where(fn ($q) => Like::any($q, ['name', 'email'], Like::pattern($search))))
            ->when($input['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($input['role'] ?? null, fn ($query, int|string $role) => $query->where('role_id', $role))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")
            ->orderBy('name')->orderBy('id')
            ->paginate((int) ($input['per_page'] ?? Contract::PER_PAGE_DEFAULT));

        return ManagedUserResource::collection($users)->additional(['meta' => ['counts' => [
            'active' => (int) ($counts['active'] ?? 0),
            'pending' => (int) ($counts['pending'] ?? 0),
            'suspended' => (int) ($counts['suspended'] ?? 0),
        ]]]);
    }

    public function show(Request $request, User $user): ManagedUserResource
    {
        $sessions = Gate::allows('access.view_activity') ? SessionControl::open($user)->map(fn (object $session) => [
            'ip' => $session->ip_address,
            'device' => Device::name($session->user_agent),
            'last_active_at' => Carbon::createFromTimestamp($session->last_activity)->toIso8601String(),
            'is_this_one' => $request->hasSession() && $session->id === $request->session()->getId(),
        ])->values() : null;

        return ManagedUserResource::make($user->load('role'))->additional(['meta' => [
            'permissions' => $this->access->permissions($user),
            'sessions' => $sessions,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $role = $this->role($request, $input['role_id'] ?? Role::named(Role::MEMBER)->id);
        $password = TemporaryPassword::make();

        $user = DB::transaction(function () use ($request, $input, $role, $password) {
            $user = new User(['name' => $input['name'], 'email' => $input['email'], 'password' => $password]);
            $user->forceFill(['role_id' => $role->id, 'must_change_password' => true])->save();
            AccessEvent::record($request->user(), 'user.created', $user, details: ['role' => $role->name]);

            return $user;
        });

        return $this->withPassword($user, $password)->setStatusCode(201);
    }

    public function update(Request $request, User $user): ManagedUserResource
    {
        $this->ensureManages($request, $user);
        $input = $this->validated($request, $user);
        $changesRole = isset($input['role_id']) && (int) $input['role_id'] !== $user->role_id;
        $role = $changesRole ? $this->role($request, (int) $input['role_id']) : null;

        DB::transaction(function () use ($request, $user, $input, $role) {
            $before = $user->role?->name;
            $user->fill(['name' => $input['name'] ?? $user->name, 'email' => $input['email'] ?? $user->email]);
            $fields = array_keys($user->getDirty());
            $movedEmail = $user->isDirty('email');
            if ($role) {
                $user->role_id = $role->id;
            }
            $user->save();
            if ($movedEmail) {
                SessionControl::end($user);
            }
            if ($fields) {
                AccessEvent::record($request->user(), 'user.updated', $user, details: ['fields' => $fields]);
            }
            if ($role) {
                AccessEvent::record($request->user(), 'user.role_changed', $user, details: ['from' => $before, 'to' => $role->name]);
            }
        });

        return ManagedUserResource::make($user->load('role'));
    }

    public function status(Request $request, User $user): ManagedUserResource
    {
        $this->ensureManages($request, $user);
        $status = AccountStatus::from($request->validate(['status' => ['required', Rule::in(['active', 'suspended'])]])['status']);

        DB::transaction(function () use ($request, $user, $status) {
            $before = $user->status;
            if ($before === $status) {
                return;
            }
            $user->forceFill(['status' => $status])->save();
            if ($status === AccountStatus::Suspended) {
                SessionControl::end($user);
            }
            AccessEvent::record($request->user(), match (true) {
                $status === AccountStatus::Suspended => 'user.suspended',
                $before === AccountStatus::Pending => 'user.approved',
                default => 'user.restored',
            }, $user);
        });

        return ManagedUserResource::make($user->load('role'));
    }

    public function password(Request $request, User $user): JsonResponse
    {
        $this->ensureManages($request, $user);
        $password = TemporaryPassword::make();

        DB::transaction(function () use ($request, $user, $password) {
            $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
            SessionControl::end($user);
            AccessEvent::record($request->user(), 'user.password_reset', $user);
        });

        return $this->withPassword($user, $password);
    }

    public function signOut(Request $request, User $user): Response
    {
        $this->ensureManages($request, $user);
        SessionControl::end($user);
        AccessEvent::record($request->user(), 'user.signed_out', $user);

        return response()->noContent();
    }

    public function destroy(Request $request, User $user, DeleteAccount $delete): Response
    {
        $this->ensureManages($request, $user);
        $typed = $request->validate(['email' => ['required', 'string']])['email'];
        if (mb_strtolower(trim($typed)) !== $user->email) {
            throw ValidationException::withMessages(['email' => 'This doesn’t match the account’s email.']);
        }
        $delete->handle($request->user(), $user);

        return response()->noContent();
    }

    private function validated(Request $request, ?User $user = null): array
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }
        $presence = $user ? ['sometimes', 'required'] : ['required'];

        return $request->validate([
            'name' => [...$presence, 'string', 'max:'.Contract::PROFILE_NAME_MAX],
            'email' => [...$presence, 'string', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'role_id' => ['sometimes', 'required', 'integer', Rule::exists('roles', 'id')],
        ]);
    }

    private function role(Request $request, int $id): Role
    {
        $role = Role::query()->findOrFail($id);
        if ($role->key !== Role::MEMBER) {
            Gate::authorize('access.assign_roles');
        }
        if ($request->route('user')) {
            Gate::authorize('access.assign_roles');
        }
        abort_if($role->isSuperAdmin(), 403, 'Only one account can be the super admin.');
        abort_unless($this->access->grants($request->user(), $role), 403, 'You can’t give a role with more access than your own.');

        return $role;
    }

    private function ensureManages(Request $request, User $user): void
    {
        abort_if($request->user()->is($user), 403, 'Change your own account in Settings.');
        abort_if($this->access->isSuperAdmin($user), 403, 'Nobody can change the super admin’s account.');
        abort_unless($this->access->manages($request->user(), $user), 403, 'This account has more access than yours.');
    }

    private function withPassword(User $user, string $password): JsonResponse
    {
        return ManagedUserResource::make($user->load('role'))
            ->additional(['meta' => ['temporary_password' => $password]])
            ->response()
            ->header('Cache-Control', 'no-store, private');
    }
}
