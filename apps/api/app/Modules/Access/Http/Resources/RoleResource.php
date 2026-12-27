<?php

namespace App\Modules\Access\Http\Resources;

use App\Modules\Access\Services\AccessControl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $access = app(AccessControl::class);

        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'permissions' => $access->granted($this->resource),
            'users_count' => (int) ($this->users_count ?? 0),
            'grantable' => $access->grants($request->user(), $this->resource),
        ];
    }
}
