<?php

namespace App\Modules\Planner\Http\Resources;

use App\Modules\Planner\Models\TimeBlock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimeBlock
 */
class TimeBlockResource extends JsonResource
{
    public const TASK = 'task:id,title,status,cancel_reason,fallback,fallback_done,priority,habit,task_type_id,goal_id';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'start_minute' => $this->start_minute,
            'minutes' => $this->minutes,
            'title' => $this->task->title ?? $this->title,
            'logged' => $this->whenHas('logged', fn ($logged) => (bool) $logged),
            'task' => $this->task ? [
                'id' => $this->task->id,
                'title' => $this->task->title,
                'status' => $this->task->status,
                'cancel_reason' => $this->task->cancel_reason,
                'fallback' => $this->task->fallback,
                'fallback_done' => (bool) $this->task->fallback_done,
                'priority' => $this->task->priority,
                'habit' => $this->task->habit,
                'task_type_id' => $this->task->task_type_id,
                'goal_id' => $this->task->goal_id,
            ] : null,
        ];
    }
}
