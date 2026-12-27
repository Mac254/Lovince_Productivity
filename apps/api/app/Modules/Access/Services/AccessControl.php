<?php

namespace App\Modules\Access\Services;

use App\Modules\Access\Models\Role;
use App\Modules\Users\Models\User;
use App\Providers\PermissionRegistry;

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
        return ! $actor->is($user) && (! $user->role || $this->grants($actor, $user->role));
    }

    public function grants(User $actor, Role $role): bool
    {
        return ! $role->isSuperAdmin()
            && ($this->isSuperAdmin($actor) || ! array_diff($role->permissions, $this->permissions($actor)));
    }
}
