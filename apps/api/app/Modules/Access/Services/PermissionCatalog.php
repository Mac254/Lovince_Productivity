<?php

namespace App\Modules\Access\Services;

use App\Providers\PermissionRegistry;
use Illuminate\Support\Str;

final class PermissionCatalog
{
    private const LABELS = ['Accounting' => 'Money', 'Clock' => 'Focus clock', 'Users' => 'Own profile', 'Access' => 'Users and access', 'Tracker' => 'Tracked time'];

    public function __construct(private readonly PermissionRegistry $registry) {}

    public function groups(): array
    {
        return collect($this->registry->byModule())->filter()->map(fn (array $permissions, string $module) => [
            'key' => Str::snake($module),
            'label' => self::LABELS[$module] ?? $module,
            'permissions' => array_map(fn (string $permission) => [
                'name' => $permission,
                'label' => Str::ucfirst(str_replace('_', ' ', Str::after($permission, '.'))),
            ], $permissions),
        ])->values()->all();
    }

    public function complete(array $permissions): array
    {
        $all = $this->registry->all();
        $views = array_map(fn (string $permission) => Str::before($permission, '.').'.view', $permissions);
        if (preg_grep('/^access\./', $permissions)) {
            $views[] = 'access.view_users';
        }

        return array_values(array_intersect($all, [...$permissions, ...$views]));
    }
}
