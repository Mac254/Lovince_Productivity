<?php

namespace App\Modules\Access\Console\Commands;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Models\Role;
use App\Modules\Users\Enums\AccountStatus;
use App\Modules\Users\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('focus:super-admin {email : The account to give full access}')]
#[Description('Make an existing account an active super admin')]
class MakeSuperAdmin extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', mb_strtolower(trim($this->argument('email'))))->first();
        if (! $user) {
            $this->components->error('No account has that email.');

            return self::FAILURE;
        }

        $user->forceFill(['role_id' => Role::named(Role::SUPER_ADMIN)->id, 'status' => AccountStatus::Active])->save();
        AccessEvent::record(null, 'user.role_changed', $user, details: ['to' => 'Super admin', 'from' => null]);
        $this->components->info('This account is now a super admin.');

        return self::SUCCESS;
    }
}
