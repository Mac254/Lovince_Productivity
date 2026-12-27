<?php

namespace App\Modules\Access\Http\Controllers;

use App\Modules\Access\Models\AccessEvent;
use App\Shared\Http\Controllers\Controller;
use App\Support\Contract;
use Illuminate\Http\JsonResponse;

class ActivityController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $events = AccessEvent::query()->latest('id')->paginate(Contract::PER_PAGE_DEFAULT);

        return response()->json([
            'data' => $events->getCollection()->map(fn (AccessEvent $event) => [
                'id' => $event->id,
                'action' => $event->action,
                'actor' => $event->actor,
                'subject' => $event->subject,
                'details' => $event->details,
                'created_at' => $event->created_at->toIso8601String(),
            ]),
            'meta' => ['current_page' => $events->currentPage(), 'last_page' => $events->lastPage(), 'per_page' => $events->perPage(), 'total' => $events->total()],
        ]);
    }
}
