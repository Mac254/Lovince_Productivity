<?php

namespace App\Modules\Access\Http\Resources;

use App\Modules\Access\Services\AccessControl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ManagedUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status->value,
            'role' => $this->role?->only(['id', 'key', 'name']),
            'must_change_password' => $this->must_change_password,
            'created_at' => $this->created_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'is_you' => $request->user()->is($this->resource),
            'manageable' => app(AccessControl::class)->manages($request->user(), $this->resource),
        ];
    }
}
