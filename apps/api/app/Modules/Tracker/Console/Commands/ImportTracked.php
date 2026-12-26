<?php

namespace App\Modules\Tracker\Console\Commands;

use App\Modules\Tracker\Actions\ImportTrackedTime;
use App\Modules\Users\Models\User;
use App\Modules\Users\Services\AccountTimezone;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

#[Signature('tracker:import {user : The account id} {--file=php://stdin : JSON to read}')]
#[Description('Save the time recorded by the activity tracker on this computer')]
class ImportTracked extends Command
{
    public function handle(ImportTrackedTime $import): int
    {
        $user = User::query()->find($this->argument('user'));
        if (! $user) {
            $this->components->error('No account has that id.');

            return self::FAILURE;
        }

        $input = json_decode((string) file_get_contents($this->option('file')), true);
        $validator = Validator::make(is_array($input) ? $input : [], [
            'days' => ['required', 'array', 'max:31'],
            'days.*.date' => ['required', 'date_format:Y-m-d', 'distinct'],
            'days.*.entries' => ['present', 'array', 'max:500'],
            'days.*.entries.*.kind' => ['required', Rule::in(ImportTrackedTime::KINDS)],
            'days.*.entries.*.name' => ['required', 'string', 'max:300'],
            'days.*.entries.*.detail' => ['nullable', 'string', 'max:300'],
            'days.*.entries.*.seconds' => ['required', 'integer', 'min:1', 'max:86400'],
        ]);
        if ($validator->fails()) {
            $this->components->error($validator->errors()->first());

            return self::FAILURE;
        }

        $saved = AccountTimezone::run($user, fn () => $import->handle($user, $validator->validated()['days']));
        $this->components->info("Saved {$saved} tracked ".str('entry')->plural($saved).'.');

        return self::SUCCESS;
    }
}
