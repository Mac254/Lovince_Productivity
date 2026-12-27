<?php

namespace App\Modules\Access\Console\Commands;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Models\Role;
use App\Modules\Users\Enums\AccountStatus;
use App\Modules\Users\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('focus:super-admin {email : The account to give full access when there is no super admin}')]
#[Description('Make an existing account the super admin when there is none')]
class MakeSuperAdmin extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', mb_strtolower(trim($this->argument('email'))))->first();
        if (! $user) {
            $this->components->error('No account has that email.');

            return self::FAILURE;
        }

        $role = Role::named(Role::SUPER_ADMIN);
        if ($role->users()->exists()) {
            $this->components->error('There is already a super admin.');

            return self::FAILURE;
        }

        $user->forceFill(['role_id' => $role->id, 'status' => AccountStatus::Active])->save();
        AccessEvent::record(null, 'user.role_changed', $user, details: ['to' => 'Super admin', 'from' => null]);
        $this->components->info('This account is now the super admin.');

        return self::SUCCESS;
    }
}
