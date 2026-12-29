<?php

namespace App\Modules\Dashboard\Http\Controllers\V2;

use App\Modules\Dashboard\Models\DashboardLayout;
use App\Shared\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LayoutController extends Controller
{
    public const MOVABLE = ['plan', 'highlights', 'upcoming', 'money', 'goals', 'types', 'activity', 'integration', 'journal', 'achievements', 'blockers', 'quote'];

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present(DashboardLayout::query()->whereBelongsTo($request->user())->first())]);
    }

    public function update(Request $request): JsonResponse
    {
        $input = $request->validate([
            'widgets' => ['present', 'array', 'max:'.count(self::MOVABLE)],
            'widgets.*.id' => ['required', 'string', 'distinct', Rule::in(self::MOVABLE)],
            'widgets.*.hidden' => ['required', 'boolean'],
            'widgets.*.size' => ['required', Rule::in(['half', 'full'])],
        ]);

        $layout = DashboardLayout::query()->whereBelongsTo($request->user())->firstOrNew();
        $layout->user()->associate($request->user());
        $layout->widgets = array_values($input['widgets']);
        $layout->save();

        return response()->json(['data' => $this->present($layout)]);
    }

    public function destroy(Request $request): JsonResponse
    {
        DashboardLayout::query()->whereBelongsTo($request->user())->delete();

        return response()->json(['data' => $this->present(null)]);
    }

    /**
     * @return array{widgets: list<array{id: string, hidden: bool, size: string}>, customised: bool}
     */
    private function present(?DashboardLayout $layout): array
    {
        $saved = collect($layout?->widgets ?? [])->filter(fn (array $w) => in_array($w['id'] ?? null, self::MOVABLE, true))->keyBy('id');
        $missing = collect(self::MOVABLE)->diff($saved->keys())->map(fn (string $id) => ['id' => $id, 'hidden' => false, 'size' => $this->size($id)]);

        return ['widgets' => $saved->values()->concat($missing)->values()->all(), 'customised' => $layout !== null];
    }

    private function size(string $id): string
    {
        return in_array($id, ['plan', 'money', 'activity', 'quote'], true) ? 'full' : 'half';
    }
}
