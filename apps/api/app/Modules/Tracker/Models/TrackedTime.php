<?php

namespace App\Modules\Tracker\Models;

use App\Modules\Books\Models\BookReading;
use App\Modules\Users\Models\User;
use App\Shared\Database\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['date', 'kind', 'name', 'detail', 'seconds'])]
class TrackedTime extends Model
{
    use OwnedByUser;

    protected function casts(): array
    {
        return ['seconds' => 'integer', 'logged_minutes' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reading(): BelongsTo
    {
        return $this->belongsTo(BookReading::class, 'book_reading_id');
    }
}
