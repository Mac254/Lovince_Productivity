<?php

namespace App\Modules\Access\Http\Controllers;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Models\AccessUsage;
use App\Modules\Access\Services\PermissionCatalog;
use App\Shared\Http\Controllers\Controller;
use App\Shared\Support\Like;
use App\Support\Contract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ActivityController extends Controller
{
    private const TYPES = [
        'sign-ins' => ['auth.'],
        'accounts' => ['user.'],
        'roles' => ['role.', 'registration.'],
    ];

    public function events(Request $request): JsonResponse
    {
        $input = $request->validate([...$this->filters(), 'type' => ['nullable', Rule::in(array_keys(self::TYPES))]]);

        $events = AccessEvent::query()
            ->when($input['type'] ?? null, fn ($query, string $type) => $query->where(function ($q) use ($type) {
                foreach (self::TYPES[$type] as $prefix) {
                    $q->orWhereLike('action', "{$prefix}%");
                }
            }))
            ->when($input['user'] ?? null, fn ($query, int|string $user) => $query->where(fn ($q) => $q->where('actor_id', $user)->orWhere('user_id', $user)))
            ->when($input['search'] ?? null, fn ($query, string $search) => $query->where(fn ($q) => Like::any($q, ['actor', 'subject', 'ip', 'device'], Like::pattern($search))))
            ->latest('id')->paginate(Contract::PER_PAGE_DEFAULT);

        return $this->page($events, fn (AccessEvent $event) => [
            ...$event->only(['id', 'action', 'actor', 'actor_role', 'subject', 'details', 'ip', 'device']),
            'created_at' => $event->created_at->toIso8601String(),
        ]);
    }

    public function usage(Request $request): JsonResponse
    {
        $input = $request->validate($this->filters());

        $usage = AccessUsage::query()->with('user:id,name,email')
            ->when($input['user'] ?? null, fn ($query, int|string $user) => $query->where('user_id', $user))
            ->when($input['search'] ?? null, fn ($query, string $search) => $query->where(fn ($q) => $q
                ->where(fn ($own) => Like::any($own, ['ip', 'device'], Like::pattern($search)))
                ->orWhereIn('area', PermissionCatalog::matching($search))
                ->orWhereHas('user', fn ($user) => $user->where(fn ($own) => Like::any($own, ['name', 'email'], Like::pattern($search))))))
            ->latest('last_used_at')->orderByDesc('id')->paginate(Contract::PER_PAGE_DEFAULT);

        return $this->page($usage, fn (AccessUsage $row) => [
            ...$row->only(['id', 'ip', 'device', 'views', 'changes']),
            'area' => PermissionCatalog::label($row->area),
            'user' => $row->user->only(['id', 'name', 'email']),
            'last_used_at' => $row->last_used_at->toIso8601String(),
        ]);
    }

    private function filters(): array
    {
        return ['search' => ['nullable', 'string', 'max:'.Contract::SEARCH_MAX], 'user' => ['nullable', 'integer']];
    }

    private function page(LengthAwarePaginator $page, callable $row): JsonResponse
    {
        return response()->json([
            'data' => collect($page->items())->map($row)->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
