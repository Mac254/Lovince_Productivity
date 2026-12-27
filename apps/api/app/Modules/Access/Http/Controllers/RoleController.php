<?php

namespace App\Modules\Access\Http\Controllers;

use App\Modules\Access\Http\Resources\RoleResource;
use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\AccessControl;
use App\Modules\Access\Services\PermissionCatalog;
use App\Shared\Http\Controllers\Controller;
use App\Support\Contract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function __construct(private readonly AccessControl $access, private readonly PermissionCatalog $catalog) {}

    public function index(): AnonymousResourceCollection
    {
        $roles = Role::query()->withCount('users')->orderByRaw('CASE WHEN "key" IS NULL THEN 1 ELSE 0 END')->orderBy('id')->get();

        return RoleResource::collection($roles)->additional(['meta' => ['groups' => $this->catalog->groups()]]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $role = DB::transaction(function () use ($request, $input) {
            $role = Role::query()->create($input);
            AccessEvent::record($request->user(), 'role.created', subject: $role->name, details: ['permissions' => $role->permissions]);

            return $role;
        });

        return RoleResource::make($role->loadCount('users'))->response()->setStatusCode(201);
    }

    public function update(Request $request, Role $role): RoleResource
    {
        abort_if($role->isSuperAdmin(), 403, 'The super admin role always has every permission.');
        abort_unless($this->access->grants($request->user(), $role), 403, 'This role has more access than yours.');
        $input = $this->validated($request, $role);

        DB::transaction(function () use ($request, $role, $input) {
            $before = $role->permissions;
            $role->update($input);
            AccessEvent::record($request->user(), 'role.updated', subject: $role->name, details: [
                'added' => array_values(array_diff($role->permissions, $before)),
                'removed' => array_values(array_diff($before, $role->permissions)),
            ]);
        });

        return RoleResource::make($role->loadCount('users'));
    }

    public function destroy(Request $request, Role $role): Response
    {
        abort_if($role->key !== null, 403, 'Built-in roles can’t be deleted.');
        abort_unless($this->access->grants($request->user(), $role), 403, 'This role has more access than yours.');

        DB::transaction(function () use ($request, $role) {
            abort_if($role->users()->lockForUpdate()->exists(), 409, 'Move the people with this role to another one first.');
            $role->delete();
            AccessEvent::record($request->user(), 'role.deleted', subject: $role->name);
        });

        return response()->noContent();
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:'.Contract::ROLE_NAME_MAX, Rule::unique('roles')->ignore($role)],
            'description' => ['nullable', 'string', 'max:'.Contract::ROLE_DESCRIPTION_MAX],
            'permissions' => ['present', 'array', 'max:500'],
            'permissions.*' => ['string', 'distinct', Rule::in(collect($this->catalog->groups())->pluck('permissions')->flatten(1)->pluck('name'))],
        ]);
        $input['permissions'] = $this->catalog->complete($input['permissions']);
        abort_if(
            array_diff($input['permissions'], $this->access->permissions($request->user())),
            403,
            'You can’t give a permission you don’t have.',
        );

        return $input;
    }
}
