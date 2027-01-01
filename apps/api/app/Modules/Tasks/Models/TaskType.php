<?php

namespace App\Modules\Tasks\Models;

use App\Modules\Goals\Enums\GoalTone;
use App\Modules\Tasks\Database\Factories\TaskTypeFactory;
use App\Modules\Users\Models\User;
use App\Shared\Database\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A user's own kind of task (Study, Personal, Review…). Deleting one keeps its tasks.
 */
#[Fillable(['name', 'tone'])]
#[UseFactory(TaskTypeFactory::class)]
class TaskType extends Model
{
    /** @use HasFactory<TaskTypeFactory> */
    use HasFactory;

    use OwnedByUser;

    protected $attributes = ['tone' => 'blue'];

    protected function casts(): array
    {
        return ['tone' => GoalTone::class];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
