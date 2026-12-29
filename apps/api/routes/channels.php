<?php

use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{id}', fn (User $user, int $id) => $user->id === $id);
