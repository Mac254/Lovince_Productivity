<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Models\ChatItem;
use App\Modules\Tracker\Models\TrackedTime;
use App\Modules\Users\Models\User;
use App\Support\Contract;
use Illuminate\Support\Carbon;

final class TrackedMinutes
{
    private const CONFIDENCE = 0.6;

    public function __construct(private readonly ProjectModel $model) {}

    public function suggest(User $user, string $text, Carbon $date): ?array
    {
        $project = $this->model->project($text, self::CONFIDENCE);
        if ($project === null || $this->used($user, $project, $date)) {
            return null;
        }

        $seconds = TrackedTime::query()->whereBelongsTo($user)
            ->where(['kind' => 'project', 'name' => $project])->whereDate('date', $date)->sum('seconds');
        $minutes = min((int) round($seconds / 60), Contract::TASK_NOTE_MINUTES_MAX);

        return $minutes > 0 ? ['project' => $project, 'minutes' => $minutes] : null;
    }

    public function used(User $user, string $project, Carbon $date): bool
    {
        return ChatItem::query()->whereBelongsTo($user)->where('state', ChatItem::SAVED)
            ->whereDate('date', $date)->where('data->tracked_project', $project)->exists();
    }
}
