<?php

namespace App\Modules\Dashboard\Http\Controllers\V2;

use App\Modules\Dashboard\Services\DashboardSummary;
use App\Shared\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WidgetController extends Controller
{
    public function __invoke(Request $request, DashboardSummary $summary, string $widget): JsonResponse
    {
        abort_unless(in_array($widget, DashboardSummary::WIDGETS, true), 404);

        return response()->json(['data' => $summary->widget($request->user(), $widget)]);
    }
}
