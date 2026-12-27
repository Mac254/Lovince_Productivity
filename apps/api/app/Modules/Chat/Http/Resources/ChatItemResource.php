<?php

namespace App\Modules\Chat\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChatItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->data;

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'state' => $this->state,
            'title' => $this->title,
            'likely_work' => $data['looks_like_work'] ?? false,
            'date' => $this->date->toDateString(),
            'minutes' => $data['minutes'] ?? null,
            'chapters' => $data['chapters'] ?? 0,
            'ongoing' => ($data['after'] ?? null) === 'in_progress',
            'planned' => $data['planned'] ?? false,
            'due' => $data['due'] ?? null,
            'created' => $data['created'] ?? false,
            'suggested_type' => $this->state === 'saved' ? ($data['suggested_type'] ?? null) : null,
            'suggested_time' => $this->state === 'saved' ? ($data['suggested_time'] ?? null) : null,
            'text' => $this->kind === 'journal' ? ($data['text'] ?? null) : null,
            'question' => $data['question'] ?? null,
            'choices' => $data['choices'] ?? [],
            'amount' => $data['amount'] ?? null,
            'amounts' => $data['amounts'] ?? [],
            'notice' => $this->state === 'draft' ? ($data['notice'] ?? null) : null,
            'transaction_type' => $this->kind === 'money' ? $data['type'] : null,
            'account_id' => $data['account_id'] ?? null,
            'to_account_id' => $data['to_account_id'] ?? null,
            'category_id' => $data['category_id'] ?? null,
        ];
    }
}
