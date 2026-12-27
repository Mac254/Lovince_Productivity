<?php

namespace App\Modules\Access\Http\Controllers;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Services\Registration;
use App\Shared\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RegistrationController extends Controller
{
    public function __construct(private readonly Registration $registration) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => ['mode' => $this->registration->mode()]]);
    }

    public function update(Request $request): JsonResponse
    {
        $mode = $request->validate(['mode' => ['required', Rule::in(Registration::MODES)]])['mode'];
        $before = $this->registration->mode();
        if ($before !== $mode) {
            $this->registration->change($mode);
            AccessEvent::record($request->user(), 'registration.changed', details: ['from' => $before, 'to' => $mode]);
        }

        return $this->show();
    }
}
