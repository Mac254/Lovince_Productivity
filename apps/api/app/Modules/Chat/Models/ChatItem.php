<?php

namespace App\Modules\Chat\Models;

use App\Modules\Users\Models\User;
use App\Shared\Database\OwnedByUser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['kind', 'state', 'title', 'date', 'data'])]
class ChatItem extends Model
{
    use OwnedByUser;

    public const DRAFT = 'draft';

    public const SAVED = 'saved';

    public const UNDONE = 'undone';

    protected function casts(): array
    {
        return ['date' => 'date', 'data' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'chat_message_id');
    }
}
