<?php

namespace App\Modules\Chat\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChatMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_key' => $this->client_key,
            'body' => $this->body,
            'reply' => $this->reply,
            'created_at' => $this->created_at->toJSON(),
            'items' => ChatItemResource::collection($this->items),
            'changed' => ChatItemResource::collection($this->whenLoaded('changed', fn () => $this->changed, [])),
        ];
    }
}
