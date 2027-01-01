<?php

namespace App\Modules\Clock\Models;

use App\Modules\Users\Models\User;
use App\Shared\Database\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['state', 'revision'])]
class FocusTimer extends Model
{
    use OwnedByUser;

    protected function casts(): array
    {
        return ['state' => 'array', 'revision' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
