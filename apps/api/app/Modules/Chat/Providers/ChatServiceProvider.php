<?php

namespace App\Modules\Chat\Providers;

use App\Modules\Chat\Services\ProjectModel;
use App\Shared\Support\ModuleProvider;

class ChatServiceProvider extends ModuleProvider
{
    public function register(): void
    {
        parent::register();

        $this->app->bind(ProjectModel::class, fn () => new ProjectModel(config('chat.project_model')));
    }
}
