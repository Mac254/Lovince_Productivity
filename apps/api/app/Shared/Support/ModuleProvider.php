<?php

namespace App\Shared\Support;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;

/**
 * Base for a module's service provider. Loads what the module has by convention: `Config/*.php`
 * (merged under the file's name), `Database/Migrations`, `Resources/views` (as `<module>::`), `Routes/api.php` (under `/api/v1` with the
 * `api` middleware group), `Routes/api_v2.php` (under `/api/v2`) and the policies listed in `$policies`.
 */
abstract class ModuleProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> Model => policy. */
    protected array $policies = [];

    public function register(): void
    {
        foreach (glob($this->modulePath('Config/*.php')) ?: [] as $file) {
            $this->mergeConfigFrom($file, basename($file, '.php'));
        }
    }

    public function boot(): void
    {
        foreach ($this->policies as $model => $policy) {
            Gate::policy($model, $policy);
        }

        if (is_dir($this->modulePath('Database/Migrations'))) {
            $this->loadMigrationsFrom($this->modulePath('Database/Migrations'));
        }

        if (is_dir($this->modulePath('Resources/views'))) {
            $this->loadViewsFrom($this->modulePath('Resources/views'), strtolower(basename($this->modulePath())));
        }

        if (! $this->app->routesAreCached()) {
            foreach (['api.php' => 'api/v1', 'api_v2.php' => 'api/v2'] as $file => $prefix) {
                if (is_file($this->modulePath("Routes/{$file}"))) {
                    Route::middleware('api')->prefix($prefix)->group($this->modulePath("Routes/{$file}"));
                }
            }
        }
    }

    protected function modulePath(string $path = ''): string
    {
        return dirname((string) (new ReflectionClass(static::class))->getFileName(), 2).($path === '' ? '' : "/{$path}");
    }
}
