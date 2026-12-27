<?php

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Services\AccessControl;
use App\Modules\Users\Models\User;
use App\Modules\Users\Services\SessionControl;
use App\Shared\Support\WebpImage;
use Illuminate\Support\Facades\DB;

final class DeleteAccount
{
    public function __construct(private readonly AccessControl $access) {}

    public function handle(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user) {
            SessionControl::end($user);
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            DB::table('personal_access_tokens')->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)->delete();
            $user->delete();
            $this->access->ensureSuperAdminRemains();
            AccessEvent::record($actor, 'user.deleted', subject: $user->email);
        });

        WebpImage::deleteOwnedBy($user->id);
    }
}
