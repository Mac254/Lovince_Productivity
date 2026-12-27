<?php

namespace App\Modules\Access\Services;

use App\Modules\Access\Models\Role;
use App\Modules\Users\Enums\AccountStatus;
use App\Modules\Users\Models\User;
use App\Providers\PermissionRegistry;
use Illuminate\Validation\ValidationException;

final class AccessControl
{
    public function __construct(private readonly PermissionRegistry $registry) {}

    public function permissions(User $user): array
    {
        $role = $user->role;

        return $role ? $this->granted($role) : [];
    }

    public function granted(Role $role): array
    {
        return $role->isSuperAdmin()
            ? $this->registry->all()
            : array_values(array_intersect($this->registry->all(), $role->permissions));
    }

    public function allows(User $user, string $permission): bool
    {
        return in_array($permission, $this->permissions($user), true);
    }

    public function isSuperAdmin(User $user): bool
    {
        return $user->role?->isSuperAdmin() ?? false;
    }

    public function manages(User $actor, User $user): bool
    {
        if ($actor->is($user)) {
            return false;
        }

        return $this->isSuperAdmin($actor) || ($user->role ? $this->grants($actor, $user->role) : true);
    }

    public function grants(User $actor, Role $role): bool
    {
        return $this->isSuperAdmin($actor)
            || (! $role->isSuperAdmin() && ! array_diff($role->permissions, $this->permissions($actor)));
    }

    public function ensureSuperAdminRemains(): void
    {
        $remains = User::query()->where('status', AccountStatus::Active)
            ->whereIn('role_id', Role::query()->where('key', Role::SUPER_ADMIN)->select('id'))->exists();
        if (! $remains) {
            throw ValidationException::withMessages(['user' => 'At least one active super admin has to remain.']);
        }
    }
}
