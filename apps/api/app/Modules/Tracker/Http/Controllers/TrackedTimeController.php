<?php

namespace App\Modules\Tracker\Http\Controllers;

use App\Modules\Tracker\Services\TrackedSummary;
use App\Shared\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackedTimeController extends Controller
{
    public function __invoke(Request $request, TrackedSummary $summary): JsonResponse
    {
        $input = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return response()->json(['data' => $summary->for($request->user(), $input['from'], $input['to'])]);
    }
}
