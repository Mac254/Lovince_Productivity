<?php

namespace App\Modules\Chat\Http\Controllers;

use App\Modules\Chat\Actions\RecordMessage;
use App\Modules\Chat\Http\Requests\ChatMessageRequest;
use App\Modules\Chat\Http\Resources\ChatMessageResource;
use App\Modules\Chat\Models\ChatMessage;
use App\Shared\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

class ChatMessageController extends Controller
{
    private const SHOWN = 50;

    public function index(Request $request): AnonymousResourceCollection
    {
        $messages = ChatMessage::query()->whereBelongsTo($request->user())
            ->with('items')->latest('id')->limit(self::SHOWN)->get();

        return ChatMessageResource::collection($messages->reverse()->values());
    }

    public function store(ChatMessageRequest $request, RecordMessage $record): JsonResponse
    {
        $day = $request->validated('said_on');
        $message = $record->handle(
            $request->user(),
            $request->validated('body'),
            $request->validated('client_key'),
            $day ? Carbon::createFromFormat('!Y-m-d', $day) : today(),
        );

        return ChatMessageResource::make($message->load('items'))->response()->setStatusCode(201);
    }
}
