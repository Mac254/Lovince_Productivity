<?php

namespace App\Console\Commands;

use App\Shared\Support\SecurityHeaderPolicy;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('focus:security-headers {url? : The running app, APP_URL by default}')]
#[Description('Request the running app and check every security header and cookie flag')]
class AuditSecurityHeaders extends Command
{
    private const PAGES = ['/login' => false, '/api/v1/auth/registration' => true, '/api/v1/auth/me' => true];

    public function handle(): int
    {
        $base = rtrim((string) ($this->argument('url') ?: config('app.url')), '/');
        $secure = str_starts_with($base, 'https://');
        $failures = 0;

        foreach (self::PAGES as $path => $api) {
            try {
                $response = Http::withUserAgent('Mozilla/5.0 (LovinceTracker security header audit)')
                    ->withHeaders(['Accept' => $api ? 'application/json' : 'text/html', 'Referer' => "{$base}/"])
                    ->withoutRedirecting()->timeout(10)->get($base.$path);
            } catch (Throwable $error) {
                $this->components->error("{$base}{$path}: {$error->getMessage()}");

                return self::FAILURE;
            }

            $this->components->info("{$path} ({$response->status()})");
            foreach (SecurityHeaderPolicy::audit($response->headers(), $api, $secure) as $finding) {
                $this->components->twoColumnDetail($finding['header'], ($finding['ok'] ? '<fg=green>OK</>' : '<fg=red>FAIL</>').' '.$finding['detail']);
                $failures += $finding['ok'] ? 0 : 1;
            }
        }

        if ($failures > 0) {
            $this->components->error("{$failures} header checks failed.");

            return self::FAILURE;
        }

        $this->components->info('Every security header is in place.');

        return self::SUCCESS;
    }
}
