<?php

namespace App\Modules\Tracker\Providers;

use App\Modules\Tracker\Console\Commands\ImportTracked;
use App\Shared\Support\ModuleProvider;

class TrackerServiceProvider extends ModuleProvider
{
    public function boot(): void
    {
        parent::boot();

        $this->commands([ImportTracked::class]);
    }
}
