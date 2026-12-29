<?php

namespace App\Modules\Settings\Http\Controllers\V2;

use App\Shared\Support\CircuitBreaker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiveController
{
    public function __invoke(Request $request, CircuitBreaker $breaker): JsonResponse
    {
        $connection = config('broadcasting.connections.reverb');

        if (config('broadcasting.default') !== 'reverb' || blank($connection['key'] ?? null) || $breaker->open('broadcast')) {
            return response()->json(['data' => ['enabled' => false]]);
        }

        return response()->json(['data' => [
            'enabled' => true,
            'key' => $connection['key'],
            'host' => $connection['options']['host'],
            'port' => (int) $connection['options']['port'],
            'scheme' => $connection['options']['scheme'] === 'https' ? 'https' : 'http',
            'channel' => "users.{$request->user()->id}",
        ]]);
    }
}
