<?php

namespace App\Modules\Access\Http\Controllers;

use App\Modules\Access\Models\AccessEvent;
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
        'usage' => [AccessEvent::USAGE],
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

        return $this->page($events, fn (AccessEvent $event) => $this->summary($event));
    }

    public function show(int $event): JsonResponse
    {
        $event = AccessEvent::query()->with(['user:id,name,email', 'actorUser:id,name,email'])->findOrFail($event);

        return response()->json(['data' => [
            ...$this->summary($event),
            'actor_user' => $event->actorUser?->only(['id', 'name', 'email']),
            'user' => $event->user?->only(['id', 'name', 'email']),
            'updated_at' => $event->updated_at?->toIso8601String(),
        ]]);
    }

    private function summary(AccessEvent $event): array
    {
        $usage = $event->action === AccessEvent::USAGE;

        return [
            ...$event->only(['id', 'action', 'actor', 'actor_role', 'details', 'ip', 'device']),
            'subject' => $usage ? PermissionCatalog::label((string) $event->subject) : $event->subject,
            'views' => $usage ? $event->views : null,
            'changes' => $usage ? $event->changes : null,
            'created_at' => $event->created_at->toIso8601String(),
        ];
    }

    public function usage(Request $request): JsonResponse
    {
        $input = $request->validate($this->filters());

        $usage = AccessEvent::query()->where('action', AccessEvent::USAGE)->with('user:id,name,email')
            ->when($input['user'] ?? null, fn ($query, int|string $user) => $query->where('user_id', $user))
            ->when($input['search'] ?? null, fn ($query, string $search) => $query->where(fn ($q) => $q
                ->where(fn ($own) => Like::any($own, ['ip', 'device', 'actor'], Like::pattern($search)))
                ->orWhereIn('subject', PermissionCatalog::matching($search))
                ->orWhereHas('user', fn ($user) => $user->where(fn ($own) => Like::any($own, ['name', 'email'], Like::pattern($search))))))
            ->latest('updated_at')->orderByDesc('id')->paginate(Contract::PER_PAGE_DEFAULT);

        return $this->page($usage, fn (AccessEvent $row) => [
            ...$row->only(['id', 'ip', 'device', 'views', 'changes']),
            'area' => PermissionCatalog::label((string) $row->subject),
            'user' => $row->user?->only(['id', 'name', 'email']) ?? ['id' => null, 'name' => $row->actor, 'email' => $row->actor],
            'last_used_at' => ($row->updated_at ?? $row->created_at)->toIso8601String(),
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
