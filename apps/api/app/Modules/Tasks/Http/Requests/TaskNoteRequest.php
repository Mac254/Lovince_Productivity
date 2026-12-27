<?php

namespace App\Modules\Tasks\Http\Requests;

use App\Support\Contract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class TaskNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('note') ?? $this->route('task'));

        return true;
    }

    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'body' => [$presence, 'string', 'min:1', 'max:'.Contract::TASK_NOTE_MAX],
            'logged_on' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
            'minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.Contract::TASK_NOTE_MINUTES_MAX],
        ];
    }

    public function messages(): array
    {
        return ['logged_on.before_or_equal' => 'You can’t log work for a future day.'];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }
}
