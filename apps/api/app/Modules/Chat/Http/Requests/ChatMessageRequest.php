<?php

namespace App\Modules\Chat\Http\Requests;

use App\Support\Contract;
use Illuminate\Foundation\Http\FormRequest;

class ChatMessageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.Contract::CHAT_MESSAGE_MAX],
            'client_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'said_on' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }
}
